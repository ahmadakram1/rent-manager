@php
    $documentTitle = 'تقرير الربح — Profit report';
    $autoprint = true;
@endphp
@extends('prints.chrome')

@section('sheet')
    @include('profit.sheet')
@endsection
