@extends('layouts.app')
@section('title', 'Impresión y escaneo · ' . config('fabos.lab.name'))
@section('ancho', 'completo')

@section('content')
    <p style="margin:0 0 1rem;font-size:.88rem"><a href="{{ route('home') }}">← Mi cuenta</a></p>
    @livewire(\App\Livewire\ImpresionYEscaneo::class)
@endsection
