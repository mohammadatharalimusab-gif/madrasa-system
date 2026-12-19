@extends('print.layout')
@section('title','ফি রসিদ') @section('subtitle','ফি আদায়ের রসিদ')
@section('content')
<table>
<tr><th>রসিদ নম্বর</th><td>{{ $payment->receipt_no }}</td><th>তারিখ</th><td>{{ \App\Http\Controllers\PrintController::bn($payment->paid_at->format('d/m/Y')) }}</td></tr>
<tr><th>ছাত্রের নাম</th><td>{{ $student?->name }}</td><th>ভর্তি নম্বর</th><td>{{ \App\Http\Controllers\PrintController::bn($student?->admission_no ?? '-') }}</td></tr>
<tr><th>বিভাগ / শ্রেণি</th><td>{{ \App\Http\Controllers\PrintController::dept($student?->department ?? '') }} / {{ $student?->class_name }}</td><th>মাধ্যম</th><td>{{ ['cash'=>'নগদ','bkash'=>'বিকাশ','bank'=>'ব্যাংক'][$payment->method] ?? $payment->method }}</td></tr>
<tr><th>খাত</th><td colspan="3">{{ $invoice?->title }} ({{ $invoice?->month }})</td></tr>
<tr><th>গৃহীত টাকা</th><td colspan="3"><b>{{ \App\Http\Controllers\PrintController::taka($payment->amount) }}</b></td></tr>
<tr><th>মোট বিল</th><td>{{ \App\Http\Controllers\PrintController::taka($invoice?->amount ?? 0) }}</td><th>ছাড়</th><td>{{ \App\Http\Controllers\PrintController::taka($invoice?->discount_amount ?? 0) }}</td></tr>
<tr><th>মোট পরিশোধ</th><td>{{ \App\Http\Controllers\PrintController::taka($paidTotal) }}</td><th>বাকি বকেয়া</th><td><b>{{ \App\Http\Controllers\PrintController::taka($due) }}</b></td></tr>
</table>
<div class="sig"><div>আদায়কারী</div><div>মাদ্রাসা প্রধান</div></div>
@endsection
