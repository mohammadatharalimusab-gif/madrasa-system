@extends('print.layout')
@section('title','হাজিরা রিপোর্ট') @section('subtitle','মাসিক হাজিরা রিপোর্ট — {{ $month }}')
@section('content')
<table><tr><th>ছাত্র</th><th>বিভাগ/শ্রেণি</th><th class="c">উপস্থিত</th><th class="c">অনুপস্থিত</th><th class="c">দেরি</th><th class="c">ছুটি</th><th class="c">মোট দিন</th><th class="c">উপস্থিতির হার</th></tr>
@forelse($rows as $r)<tr><td>{{ $r['student']->name }} ({{ $r['student']->admission_no }})</td>
<td>{{ \App\Http\Controllers\PrintController::dept($r['student']->department) }} / {{ $r['student']->class_name }}</td>
<td class="c">{{ \App\Http\Controllers\PrintController::bn($r['present']) }}</td><td class="c">{{ \App\Http\Controllers\PrintController::bn($r['absent']) }}</td><td class="c">{{ \App\Http\Controllers\PrintController::bn($r['late']) }}</td>
<td class="c">{{ \App\Http\Controllers\PrintController::bn($r['leave']) }}</td><td class="c">{{ \App\Http\Controllers\PrintController::bn($r['total']) }}</td>
<td class="c">{{ $r['percent']===null?'—':\App\Http\Controllers\PrintController::bn($r['percent']).'%' }}</td></tr>
@empty<tr><td colspan="8" class="c">কোনো ছাত্র নেই</td></tr>@endforelse</table>
<div class="sig"><div>শ্রেণি শিক্ষক</div><div>মাদ্রাসা প্রধান</div></div>
@endsection
