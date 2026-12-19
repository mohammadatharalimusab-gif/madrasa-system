@extends('print.layout')
@section('title','মাসিক হিসাব') @section('subtitle','মাসিক আয়-ব্যয়ের হিসাব — {{ $month }}')
@section('content')
<h2>ফান্ড অনুযায়ী সারসংক্ষেপ</h2>
<table><tr><th>ফান্ড</th><th class="r">শুরুর ব্যালেন্স</th><th class="r">আয়</th><th class="r">ব্যয়</th><th class="r">নিট</th><th class="r">শেষ ব্যালেন্স</th></tr>
@foreach($funds as $fund=>$f)<tr><td>{{ \App\Http\Controllers\PrintController::fund($fund) }}</td>
<td class="r">{{ \App\Http\Controllers\PrintController::taka($f['opening']) }}</td><td class="r">{{ \App\Http\Controllers\PrintController::taka($f['income']) }}</td><td class="r">{{ \App\Http\Controllers\PrintController::taka($f['expense']) }}</td>
<td class="r">{{ \App\Http\Controllers\PrintController::taka($f['income']-$f['expense']) }}</td><td class="r"><b>{{ \App\Http\Controllers\PrintController::taka($f['closing']) }}</b></td></tr>@endforeach</table>
<h2>ফি আদায়ের হিসাব</h2>
<table><tr><th>মোট বিল</th><th>ছাড়</th><th>আদায়</th><th>বকেয়া</th></tr>
<tr><td>{{ \App\Http\Controllers\PrintController::taka($invoiceTotal) }}</td><td>{{ \App\Http\Controllers\PrintController::taka($discountTotal) }}</td><td>{{ \App\Http\Controllers\PrintController::taka($collected) }}</td><td><b>{{ \App\Http\Controllers\PrintController::taka($dueTotal) }}</b></td></tr></table>
@if($defaulters->isNotEmpty())<h2>বকেয়াদার তালিকা</h2>
<table><tr><th>ছাত্র</th><th>খাত</th><th class="r">বকেয়া</th></tr>
@foreach($defaulters as $i)<tr><td>{{ $i->student?->name }}</td><td>{{ $i->title }}</td><td class="r">{{ \App\Http\Controllers\PrintController::taka($i->dueAmount()) }}</td></tr>@endforeach</table>@endif
<h2>খাতার এন্ট্রি</h2>
<table><tr><th>তারিখ</th><th>ফান্ড</th><th>ধরন</th><th>খাত</th><th class="r">টাকা</th></tr>
@forelse($entries as $e)<tr><td>{{ \App\Http\Controllers\PrintController::bn($e->date->format('d/m/Y')) }}</td><td>{{ \App\Http\Controllers\PrintController::fund($e->fund) }}</td>
<td>{{ $e->type==='income'?'আয়':'ব্যয়' }}</td><td>{{ $e->category }} {{ $e->note ? '· '.$e->note : '' }}</td>
<td class="r">{{ \App\Http\Controllers\PrintController::taka($e->amount) }}</td></tr>@empty<tr><td colspan="5" class="c">এই মাসে কোনো এন্ট্রি নেই</td></tr>@endforelse</table>
<div class="sig"><div>কোষাধ্যক্ষ</div><div>মাদ্রাসা প্রধান</div></div>
@endsection
