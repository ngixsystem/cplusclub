<style>
@font-face { font-family: Geist; src: url(data:font/woff2;base64,{{ $assets['font_latin'] }}) format('woff2'); font-weight: 100 900; unicode-range: U+0000-00FF, U+2000-206F, U+20AC, U+2116, U+2122, U+2190-2199, U+2610; }
@font-face { font-family: Geist; src: url(data:font/woff2;base64,{{ $assets['font_cyr'] }}) format('woff2'); font-weight: 100 900; unicode-range: U+0400-04FF; }
@page { size: A4; margin: 16mm 16mm 18mm }
* { box-sizing: border-box }
body { margin: 0; font-family: Geist, Arial, sans-serif; color: #18181b; font-size: 9.6pt; line-height: 1.5; -webkit-print-color-adjust: exact; print-color-adjust: exact }
.bar { background: #09090b; border-radius: 10px; padding: 12px 18px; display: flex; justify-content: space-between; align-items: center; color: #a1a1aa; font-size: 8.5pt }
.bar img { height: 24px; display: block }
h1 { font-size: 15pt; margin: 20px 0 2px; letter-spacing: -.01em; text-align: center }
.sub { text-align: center; color: #52525b; margin-bottom: 14px }
.place { display: flex; justify-content: space-between; color: #52525b; margin-bottom: 12px }
h2 { font-size: 10.5pt; margin: 14px 0 4px }
p { margin: 0 0 5px; text-align: justify }
ol { margin: 0 0 4px; padding-left: 18px } li { margin-bottom: 3px }
table { width: 100%; border-collapse: collapse; font-size: 8.8pt; margin: 4px 0 8px }
th { text-align: left; font-weight: 600; color: #52525b; font-size: 8pt; border-bottom: 1px solid #d4d4d8; padding: 5px 5px; background: #fafafa }
td { padding: 5px; border-bottom: 1px solid #ececef; vertical-align: top }
.n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums }
.tot td { font-weight: 700; border-top: 1.5px solid #18181b; border-bottom: 0 }
.muted { color: #71717a } .small { font-size: 8.3pt }
.parties { display: flex; gap: 18px; margin-top: 10px; break-inside: avoid }
.parties > div { flex: 1; border: 1px solid #e4e4e7; border-radius: 8px; padding: 10px 12px; font-size: 8.8pt }
.parties b.t { display: block; font-size: 9.5pt; margin-bottom: 4px }
.sign { margin-top: 22px; border-top: 1px solid #18181b; padding-top: 3px; font-size: 8pt; color: #52525b }
.draft { position: fixed; top: 42%; left: 0; right: 0; text-align: center; font-size: 72pt; font-weight: 800; color: rgba(220, 38, 38, .09); transform: rotate(-24deg); letter-spacing: .1em; z-index: -1 }
.warn { border: 1px solid #fca5a5; background: #fef2f2; color: #991b1b; border-radius: 8px; padding: 6px 10px; font-size: 8.5pt; margin-top: 10px }
.page { break-before: page }
.blank { display: inline-block; min-width: 140px; border-bottom: 1px solid #a1a1aa }
</style>
