@extends('master::layouts.app')

@section('title', 'Rekonsiliasi Dana Samsat')

@section('content')
    @livewire('master::livewire.samsat-fund-remittance-dashboard', ['bankCode' => $bankCode, 'role' => $role])
@endsection
