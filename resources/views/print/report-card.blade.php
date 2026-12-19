@extends('print.layout')
@section('title','রিপোর্ট কার্ড') @section('subtitle','রিপোর্ট কার্ড — {{ $exam->name }} ({{ $exam->term }})')
@section('content')
<table><tr><th>ছাত্রের নাম</th><td>{{ $student->name }}</td><th>ভর্তি নম্বর</th><td>{{ \App\Http\Controllers\PrintController::bn($student->admission_no) }}</td></tr>
<tr><th>বিভাগ / শ্রেণি</th><td colspan="3">{{ \App\Http\Controllers\PrintController::dept($student->department) }} / {{ $student->class_name }}</td></tr></table>
<table><tr><th>বিষয়</th><th class="c">মোট নম্বর</th><th class="c">পাস নম্বর</th><th class="c">প্রাপ্ত নম্বর</th><th class="c">ফল</th></tr>
@foreach($card['subjects'] as $s)<tr><td>{{ $s['subject'] }}</td><td class="c">{{ \App\Http\Controllers\PrintController::bn($s['total_marks']) }}</td>
<td class="c">{{ \App\Http\Controllers\PrintController::bn($s['pass_marks']) }}</td><td class="c">{{ $s['is_absent']?'অনুপস্থিত':($s['entered']?\App\Http\Controllers\PrintController::bn($s['marks']):'—') }}</td>
<td class="c">{{ !$s['entered']?'—':($s['passed']?'উত্তীর্ণ':'অকৃতকার্য') }}</td></tr>@endforeach
<tr><th>মোট</th><th class="c">{{ \App\Http\Controllers\PrintController::bn($card['total_possible']) }}</th><th></th><th class="c">{{ \App\Http\Controllers\PrintController::bn($card['obtained']) }}</th><th class="c">{{ \App\Http\Controllers\PrintController::bn($card['percent']) }}%</th></tr></table>
<table><tr><th>গ্রেড</th><td>{{ $card['grade'] }}</td><th>বিভাগ</th><td>{{ $card['division'] }}</td>
<th>মেধাক্রম</th><td>{{ $card['position']?\App\Http\Controllers\PrintController::bn($card['position']):'—' }}</td>
<th>ফলাফল</th><td><b>{{ $card['complete']?($card['passed']?'উত্তীর্ণ':'অকৃতকার্য'):'অসম্পূর্ণ' }}</b></td></tr></table>
<div class="sig"><div>শ্রেণি শিক্ষক</div><div>মাদ্রাসা প্রধান</div></div>
@endsection
