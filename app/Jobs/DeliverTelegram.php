<?php
namespace App\Jobs;
use App\Models\TelegramChannel;
use App\Domain\Notifications\TelegramTransport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\{Cache,DB};
class DeliverTelegram implements ShouldQueue {
    use Queueable;
    public int $tries=8;
    public int $timeout=25;
    public function __construct(public int $deliveryId){$this->onQueue('notifications');}
    public function backoff():array {return [10,30,120,600,1800];}
    /** Kinds meant for club staff: they get only the human text, no technical header or payload. */
    public const PLAIN=['link_down','link_restored','link_ticket','ticket_status','ticket_reply','monthly_report','ticket_rated','daily_digest','cash_anomaly','game_update','steam_status'];
    public static function text(string $kind,int $eventId,string $payload):string {
        $human=json_decode($payload,true)['message']??null;
        if(in_array($kind,self::PLAIN,true)&&is_string($human))return $human;
        return 'C+CLub · '.$kind.' · событие #'.$eventId."\n".(is_string($human)?$human."\n":'').$payload;
    }
    /** Inline buttons an event asks for (link follow-up, ticket rating), validated. */
    public static function buttons(string $payload):array {
        $rows=json_decode($payload,true)['buttons']??[];
        if(!is_array($rows))return [];
        $out=[];
        foreach($rows as $row){ if(!is_array($row))continue; $r=[];
            foreach($row as $b){ if(is_array($b)&&isset($b[0],$b[1])&&is_string($b[1])&&strlen($b[1])<=64)$r[]=[mb_substr((string)$b[0],0,40),$b[1]]; }
            if($r)$out[]=$r; }
        return $out;
    }
    /** Monthly PDF: rendered once per event (kept for retries), sent as a document; text fallback if PDF fails. */
    private static function sendDeck(TelegramTransport $transport,TelegramChannel $channel,object $event):array {
        $p=json_decode($event->payload,true)?:[];
        $path='decks/event-'.$event->id.'.pdf';
        try {
            $disk=\Illuminate\Support\Facades\Storage::disk('local');
            if(!$disk->exists($path)){
                $deck=app(\App\Domain\Reports\ClubDeck::class)->build(\App\Models\Club::findOrFail($event->club_id),(string)$p['month'],true);
                $disk->put($path,app(\App\Domain\Reports\DeckRenderer::class)->pdf($deck));
                $disk->put($path.'.name',\App\Domain\Reports\DeckRenderer::filename($deck));
            }
            return $transport->sendDocument($channel,$disk->get($path),(string)$disk->get($path.'.name'),(string)($p['message']??''));
        } catch(\Throwable $e){
            \Illuminate\Support\Facades\Log::warning('monthly deck pdf failed',['event'=>$event->id,'error'=>$e->getMessage()]);
            return $transport->send($channel,(string)($p['message']??'').' (PDF не удалось сформировать — откройте отчёт в C+club.)');
        }
    }

    /** Steam / CS2 status: a card picture (rendered once per event, kept for retries) with links; plain text if the picture fails. */
    private static function sendStatus(TelegramTransport $transport,TelegramChannel $channel,object $event):array {
        $p=json_decode($event->payload,true)?:[];
        $links=array_values(array_filter((array)($p['links']??[]),fn($l)=>is_array($l)&&isset($l[0],$l[1])&&str_starts_with((string)$l[1],'https://')));
        $path='status/event-'.$event->id.'.png';
        try {
            $disk=\Illuminate\Support\Facades\Storage::disk('local');
            if(!$disk->exists($path))$disk->put($path,app(\App\Domain\Games\StatusCard::class)->png($p));
            return $transport->sendPhoto($channel,$disk->get($path),(string)($p['message']??''),$links);
        } catch(\Throwable $e){
            \Illuminate\Support\Facades\Log::warning('status card failed',['event'=>$event->id,'error'=>$e->getMessage()]);
            return $transport->send($channel,(string)($p['message']??'')."\n\n".implode("\n",array_map(fn($l)=>$l[0].': '.$l[1],$links)));
        }
    }

    public function handle(TelegramTransport $transport):void {
        $lock=Cache::lock('delivery:'.$this->deliveryId,40);
        if(!$lock->get()){ $this->release(10);return; }
        try {
            $delivery=DB::table('deliveries')->find($this->deliveryId);
            if(!$delivery||in_array($delivery->status,['sent','cancelled','failed'],true))return;
            if($delivery->next_attempt_at && now()->lt($delivery->next_attempt_at)){ $this->release(max(1,(int)now()->diffInSeconds($delivery->next_attempt_at)));return; }
            $channel=TelegramChannel::find($delivery->telegram_channel_id);$event=DB::table('outbox_events')->find($delivery->outbox_event_id);
            if(!$channel||!$channel->enabled||!$event||$channel->club_id!==$event->club_id||!$channel->accepts($event->kind,json_decode($event->payload,true)?:[])){
                DB::table('deliveries')->where('id',$delivery->id)->update(['status'=>'cancelled']);return;
            }
            $number=$delivery->attempts+1;
            DB::table('deliveries')->where('id',$delivery->id)->update(['attempts'=>$number,'status'=>'sending','next_attempt_at'=>now()->addSeconds(60)]);
            $result=$event->kind==='monthly_deck'
                ? self::sendDeck($transport,$channel,$event)
                : ($event->kind==='steam_status' ? self::sendStatus($transport,$channel,$event) : $transport->send($channel,self::text($event->kind,$event->id,$event->payload),self::buttons($event->payload)));
            $success=$result['ok'];$delay=$result['retry_after']??min(1800,10*(2**min($number,7)));
            DB::transaction(function()use($delivery,$result,$success,$number,$delay){
                DB::table('delivery_attempts')->insert(['delivery_id'=>$delivery->id,'number'=>$number,'outcome'=>$success?(config('services.telegram.transport')==='fake'?'fake_sent':'sent'):(!empty($result['ambiguous'])?'unknown_acceptance':'rejected'),'http_status'=>$result['status'],'created_at'=>now()]);
                DB::table('deliveries')->where('id',$delivery->id)->update(['status'=>$success?'sent':($number>=8?'failed':'pending'),'sent_at'=>$success?now():null,'message_id'=>$success?$result['message_id']:null,'next_attempt_at'=>$success?null:now()->addSeconds($delay)]);
            });
            if(!$success){if($number>=8)$this->fail(new \RuntimeException('Telegram delivery attempts exhausted; see safe delivery log.'));else $this->release($delay);}
        }finally{$lock->release();}
    }
}
