# C+CLub — внешний API (v1), только чтение

Для внешних систем клуба (например, панели собственника). Каждый токен привязан к **одному клубу**,
может быть ограничен IP-адресами и даёт доступ только к выбранным разделам. Все запросы записываются в журнал.

## Подключение

- **Разделы токена:** `pcs` (статус мест), `shifts` (смены), `billing` (логи биллинга)
- **Базовый адрес:** `https://admin.cplusclub.tech/api/ext/v1`
- **Авторизация:** заголовок `Authorization: Bearer <токен>` (токен начинается с `ccx_`)
- **Формат:** JSON, UTF-8
- **Время:** ISO 8601 в часовом поясе клуба, например `2026-11-22T16:30:00+05:00`
- **Лимит:** 120 запросов в минуту на токен; при превышении — `429` и заголовок `Retry-After` (секунды)

```bash
curl -H "Authorization: Bearer ccx_..." https://admin.cplusclub.tech/api/ext/v1/me
```

## Ошибки

Любая ошибка возвращается так:

```json
{ "error": { "code": "ip_not_allowed", "message": "Запрос с этого IP-адреса не разрешён для токена." } }
```

| HTTP | code | Когда |
|---|---|---|
| 401 | `unauthorized` | нет токена, токен неверный или отозван |
| 403 | `ip_not_allowed` | запрос не с разрешённого IP |
| 403 | `scope_denied` | у токена нет доступа к этому разделу |
| 409 | `not_connected` | клуб не подключён к iCafeCloud |
| 422 | `bad_request`, `bad_range` | неверные параметры |
| 429 | `rate_limited` | больше 120 запросов в минуту |
| 503 | `upstream_unavailable` | iCafeCloud временно не отвечает — повторите позже |

---

## GET /me

Проверка токена: какой клуб, какие разделы доступны.

```json
{
  "client": "Панель собственника SPOT",
  "club": { "id": 1, "name": "SPOT Gaming", "timezone": "Asia/Tashkent", "currency": "UZS" },
  "scopes": ["pcs", "shifts"],
  "rate_limit_per_minute": 120,
  "server_time": "2026-11-22T16:30:00+05:00"
}
```

## GET /pcs — текущий статус мест

Раздел `pcs`. Данные в реальном времени из iCafeCloud (кешируются на 15 секунд — чаще опрашивать нет смысла).
Включены и ПК, и игровые приставки.

| Поле | Тип | Описание |
|---|---|---|
| `id`, `name` | string | номер места, как в iCafeCloud (`PC042`) |
| `type` | `pc` \| `console` | ПК или приставка |
| `zone` | string \| null | зона (`Standard`, `VIP`, …) |
| `group_id` | int \| null | группа в iCafeCloud |
| `enabled` | bool | место включено в iCafeCloud |
| `status` | `busy` \| `free` \| `disabled` | занят / свободен / отключён в iCafeCloud |
| `online` | bool \| null | ПК включён и клиент iCafe на связи. `null` — у приставок и когда iCafeCloud не прислал список ПК на связи. Выключенный ПК без сессии — это свободное место |
| `session` | object \| null | только для занятых мест |
| `session.member_id` | int \| null | id клиента в iCafeCloud (`null` — гость) |
| `session.member_account` | string \| null | логин клиента |
| `session.guest` | bool | гостевая сессия без аккаунта |
| `session.started_at` | string | начало сессии |
| `session.ends_at` | string \| null | плановое окончание |
| `session.minutes_left` | int \| null | минут осталось |

```json
{
  "data": [
    { "id": "PC001", "name": "PC001", "type": "pc", "zone": "Standard", "group_id": 1, "enabled": true,
      "status": "free", "online": true, "session": null },
    { "id": "PC042", "name": "PC042", "type": "pc", "zone": "VIP", "group_id": 3, "enabled": true,
      "status": "busy", "online": true,
      "session": { "member_id": 77, "member_account": "ali", "guest": false,
                   "started_at": "2026-11-22T15:10:00+05:00", "ends_at": "2026-11-22T17:10:00+05:00", "minutes_left": 95 } }
  ],
  "meta": { "total": 139, "busy": 41, "free": 98, "disabled": 0, "online": 52, "fetched_at": "2026-11-22T16:30:05+05:00" }
}
```

## GET /shifts — кассовые смены

Раздел `shifts`. Смены из iCafeCloud, синхронизируются каждые 15 минут.

| Параметр | По умолчанию | Описание |
|---|---|---|
| `from` | `to` − 7 дней | начало периода по времени открытия смены (`2026-11-01` или `2026-11-01T08:00:00`) |
| `to` | сейчас | конец периода |
| `status` | все | `open` или `closed` |
| `limit` | 1000 | 1–1000 |

Период — не больше 92 дней за запрос. Сортировка по времени открытия.

| Поле | Тип | Описание |
|---|---|---|
| `id` | int | уникальный id записи в C+CLub |
| `shift_id` | string | id смены в iCafeCloud |
| `operator` | string | учётка оператора |
| `status` | `open` \| `closed` | открыта / закрыта |
| `started_at`, `ended_at` | string, string \| null | открытие и закрытие |
| `cash`, `card`, `qr`, `total` | number | суммы по способам оплаты и итог |
| `refund` | number \| null | возвраты (заполняется после закрытия смены) |
| `currency` | string | валюта |
| `updated_at` | string | когда запись последний раз обновлялась |

```json
{
  "data": [
    { "id": 812, "shift_id": "1401412", "operator": "operator1", "status": "closed",
      "started_at": "2026-11-21T20:13:02+05:00", "ended_at": "2026-11-22T08:23:18+05:00",
      "cash": 2765917.6, "card": 0, "qr": 0, "total": 2765917.6, "refund": 0, "currency": "UZS",
      "updated_at": "2026-11-22T16:15:03+05:00" }
  ],
  "meta": { "from": "2026-11-15T16:30:00+05:00", "to": "2026-11-22T16:30:00+05:00", "count": 1,
            "note": "Открытые смены обновляются каждые 15 минут; итог смены окончательный после её закрытия." }
}
```

**Важно про открытые смены.** iCafeCloud выдаёт открытой смене временный номер, а при закрытии — постоянный.
Поэтому закрытая смена приходит новой записью (другие `id` и `shift_id`), а временная запись исчезает.
Самый простой способ синхронизации: раз в 15 минут запрашивайте последние 2 суток и **заменяйте целиком**
все свои записи за этот период. Закрытые смены (`status: closed`) после этого не меняются.

## GET /billing-logs — события биллинга по одному

Раздел `billing`. Сырые события из логов биллинга iCafeCloud — те же поля, что в его CSV-выгрузке.
C+CLub забирает новые события каждую минуту и хранит их у себя без ограничения по сроку
(сам iCafeCloud хранит около 6 недель; всё, что у него было на момент подключения, загружено в историю).

| Параметр | По умолчанию | Описание |
|---|---|---|
| `since` | 0 | курсор: `id` последнего полученного события; вернутся события с `id` больше него |
| `limit` | 500 | 1–1000 |
| `from`, `to` | — | фильтр по времени события (`2026-11-01` или `2026-11-01T08:00:00`, время клуба) |
| `event` | все | типы через запятую: `TOPUP,CHECKOUT,BUYOFFER` |

Сортировка по `id`. **Как синхронизироваться:** сохраните `meta.next_since` и раз в 1–2 минуты
запрашивайте `?since=<сохранённое>`; пока `meta.has_more = true`, запрашивайте следующую порцию сразу.
Так вы получите каждое событие ровно один раз. Старая история, догруженная позже, тоже получает новые `id`
и придёт через тот же курсор, поэтому для хронологии сортируйте по `occurred_at`.

| Поле | Тип | Описание |
|---|---|---|
| `id` | int | уникальный id в C+CLub, курсор |
| `log_id` | string | id события в iCafeCloud |
| `occurred_at` | string | время события |
| `event` | string | тип: `TOPUP`, `CHECKOUT`, `LOGIN`, `PRICECALC`, `BUYOFFER`, `OFFER`, `OFFER_END`, `POINTS`, `POSTPAID`, `PREPAID`, `SHIFTSTART`, `SHIFTEND`, `ACCOUNTADD`, `ACCOUNTDELETE`, `DELETEOFFER`, `MOVEOFFER`, `MOVEPOSTPAID`, `MOVEPREPAID`, `CLIENTREQUEST`, `EXPORTBILLINGLOGS` и другие |
| `member_account` | string \| null | логин клиента |
| `pc_name` | string \| null | номер ПК |
| `money`, `spend`, `card`, `bonus`, `coin` | number | суммы, как в колонках CSV |
| `used_seconds` | int \| null | использованное время в секундах |
| `details` | string \| null | описание события от iCafeCloud |
| `staff_name` | string \| null | оператор |
| `package` | string \| null | пакет / тариф |
| `currency` | string | валюта клуба |

```json
{
  "data": [
    { "id": 120431, "log_id": "649625972", "occurred_at": "2026-11-23T13:43:26+05:00", "event": "TOPUP",
      "member_account": "ali", "pc_name": "007", "money": 10000, "spend": 0, "card": 0, "bonus": 0, "coin": 0,
      "used_seconds": null, "details": "topup from cafe", "staff_name": "operator_01", "package": null, "currency": "UZS" },
    { "id": 120432, "log_id": "649626192", "occurred_at": "2026-11-23T13:46:46+05:00", "event": "CHECKOUT",
      "member_account": "ali", "pc_name": "114", "money": 0, "spend": 500, "card": 0, "bonus": 0, "coin": 0,
      "used_seconds": 300, "details": "Balance checked out by auto and used 0.00 bonus", "staff_name": "operator_02",
      "package": null, "currency": "UZS" }
  ],
  "meta": { "count": 2, "next_since": 120432, "has_more": false,
            "sync": { "live_at": "2026-11-23T14:00:05+05:00", "history_complete": true, "history_from": "2026-10-09" } }
}
```

---

## Запись: участники и бонусы

Запись выдаётся отдельными правами `members` и `bonus` и только с лимитами. О каждом начислении и каждом новом участнике владелец клуба получает сообщение в Telegram. Владелец может в любой момент остановить запись кнопкой в админке: тогда методы записи отвечают `423 writes_paused`, а чтение продолжает работать.

### GET /members?phone=998901234567 — найти участника по телефону

Право `members`. Телефон в любом формате, сравниваются последние 9 цифр: `+998 90 123-45-67` и `901234567` — один номер. Возвращаются только точные совпадения.

```json
{"data": [{"member_id": 5, "member_account": "ali", "name": "Али Валиев", "balance": 1000, "bonus": 0}], "meta": {"total": 1}}
```

### POST /members — создать участника

Право `members`. Тело: `account` (латиница, цифры, `_ . -`, 3–30 символов), `name`, `phone`, необязательно `idempotency_key`.

- Если участник с таким телефоном уже есть — `409 phone_exists`, в ответе `member` с его аккаунтом. Дубль не создаётся.
- Успех — `201`: `{"data": {"member_account": "bek_01", "member_id": 91, "member_password": "48213907"}}`. Пароль для входа на ПК показывается **один раз**, у нас он не хранится — передайте его гостю.

### POST /members/{account}/bonus — начислить бонус

Право `bonus`. Тело:

| Поле | Обязательно | |
|---|---|---|
| `amount` | да | целое число в валюте клуба, не больше лимита на одно начисление |
| `comment` | да | до 120 символов, например `BOT-7F3K2` — видно в логах iCafeCloud |
| `idempotency_key` | да | 8–100 символов, уникальный на каждое начисление (например UUID) |

Ответ `201`: `{"data": {"member_account": "ali", "amount": 5000, "comment": "BOT-7F3K2", "bonus_today": 5000, "bonus_left_today": 495000}}`.

**Повторы безопасны.** Повтор с тем же `idempotency_key` и теми же данными не начисляет второй раз и возвращает `200` с прежним ответом и `"replayed": true`. Тот же ключ с другими данными — `409 idempotency_key_reused`.

| Код | Ошибка | Что делать |
|---|---|---|
| 422 | `amount_over_limit` | сумма больше лимита на одно начисление |
| 429 | `daily_limit` | исчерпан суточный лимит токена (сутки по времени клуба) |
| 404 | `member_not_found` | нет такого аккаунта |
| 502 | `upstream_rejected` | iCafeCloud отказал, ничего не начислено — можно повторить с тем же ключом |
| 502 | `result_unknown` | iCafeCloud не ответил, начисление **могло пройти**. Не повторяйте с новым ключом: владелец проверит вручную |
| 409 | `needs_manual_check` | повтор ключа, у которого результат неизвестен |
| 423 | `writes_paused` | запись остановлена владельцем |
| 403 | `limits_not_set` | для токена не заданы лимиты |

Выдача пакетов (`/offer`) пока не включена: в iCafeCloud пакет оформляется как заказ с оплатой, и бесплатная выдача ломает сверку кассы. Вариант «купить пакет за бонусы/баланс гостя» обсуждается отдельно.

## Дальше

| Раздел | Статус |
|---|---|
| Чеки бара (`/bar-receipts`, позиции, отменённые и возвратные) | в разработке |
| Вебхуки (POST на ваш URL при событии) | после логов биллинга |
