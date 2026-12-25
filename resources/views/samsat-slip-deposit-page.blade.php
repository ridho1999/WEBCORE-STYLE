@extends('master::layouts.app')

@section('title', 'Slip Setoran Samsat')

@section('content')
    @livewire('master::livewire.samsat-slip-deposit-dashboard', ['bankCode' => $bankCode, 'role' => $role])
@endsection
