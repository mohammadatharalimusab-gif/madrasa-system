<!DOCTYPE html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title') — {{ $madrasa->name }}</title>
<style>
body{font-family:'Noto Sans Bengali','Hind Siliguri',sans-serif;color:#111;margin:0;background:#f3f4f6}
.sheet{max-width:820px;margin:16px auto;background:#fff;padding:28px;box-shadow:0 1px 8px #0002}
h1{font-size:22px;margin:0;text-align:center;color:#062e22} h2{font-size:17px;text-align:center;margin:4px 0 14px}
.sub{text-align:center;color:#555;font-size:13px} table{width:100%;border-collapse:collapse;margin:12px 0;font-size:14px}
th,td{border:1px solid #bbb;padding:6px 8px;text-align:left} th{background:#e8f3ee} .r{text-align:right}.c{text-align:center}
.head{border-bottom:3px double #c9a227;padding-bottom:10px;margin-bottom:12px}
.sig{display:flex;justify-content:space-between;margin-top:48px;font-size:13px}.sig div{border-top:1px solid #888;padding-top:4px;width:180px;text-align:center}
.btn{display:block;margin:14px auto;padding:10px 26px;background:#062e22;color:#fff;border:0;border-radius:10px;font-size:16px;cursor:pointer}
.foot{text-align:center;color:#777;font-size:11px;margin-top:18px}
@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;max-width:none}.btn{display:none}@page{margin:14mm}}
</style></head><body><div class="sheet">
<div class="head"><h1>{{ $madrasa->name }}</h1><div class="sub">@yield('subtitle')</div></div>
@yield('content')
<div class="foot">ছাপার তারিখ: {{ \App\Http\Controllers\PrintController::bn(now()->format('d/m/Y')) }}</div>
<button class="btn" onclick="window.print()">🖨️ প্রিন্ট / PDF সংরক্ষণ</button>
</div></body></html>
