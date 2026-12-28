@extends('layouts.backend')

@section('title', 'Saisir l\'argent compté')

@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <a href="{{ route('captures.index') }}" class="small"><i class="bx bx-arrow-back"></i> Toutes les captures</a>
    <h4 class="mb-1 mt-1">Saisir l'argent compté</h4>
    <p class="text-muted">{{ $capture->libelle }}, situation au {{ $capture->date_situation->format('d/m/Y') }}.</p>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-warning">{{ $errors->first() }}</div>
    @endif

    <section class="card">
        <div class="card-header">
            <h5 class="mb-1">Vos montants</h5>
            <p class="small text-muted mb-0">Notez l'argent réellement compté le jour même. Une saisie fausse s'annule, elle ne s'efface pas.</p>
        </div>
        @include('captures._releves')
    </section>
</div>
@endsection
