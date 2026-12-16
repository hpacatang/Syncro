@extends('layouts.app')

@section('page-title', 'AI Settings')
@section('page-subtitle', 'Configure your provider keys for AI-assisted drafts')

@section('content')
<div class="container-fluid py-4">
    <div class="card">
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            <p class="text-muted">Keys are encrypted before storage and are never shown again after saving. To replace a key, enter the new value for that provider.</p>

            <form method="POST" action="{{ route('ai.store') }}">
                @csrf

                <div class="row mb-3">
                    <div class="col-md-6">
                        <label for="api_key" class="form-label">API Key <span class="text-danger">*</span></label>
                        <input type="password" class="form-control @error('api_key') is-invalid @enderror" id="api_key" name="api_key" autocomplete="new-password" placeholder="Enter a provider API key" required>
                        @error('api_key')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label for="provider" class="form-label">AI Provider</label>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
                            <select name="provider" id="provider" class="form-select" required>
                                <option value="openai" @selected(old('provider') === 'openai')>OpenAI</option>
                                <option value="gemini" @selected(old('provider') === 'gemini')>Gemini</option>
                                <option value="deepseek" @selected(old('provider') === 'deepseek')>DeepSeek</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle me-2"></i> Save API key</button>
                </div>
            </form>

            <hr>
            <h2 class="h6">Provider status</h2>
            <ul class="list-group">
                @foreach(['openai' => 'OpenAI', 'gemini' => 'Gemini', 'deepseek' => 'DeepSeek'] as $provider => $label)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span>
                            {{ $label }}
                            <span class="badge {{ $configuredProviders[$provider] ? 'text-bg-success' : 'text-bg-secondary' }}">
                                {{ $configuredProviders[$provider] ? 'Available' : 'Not configured' }}
                            </span>
                            @if(in_array($provider, $savedProviders, true))
                                <span class="small text-muted">Personal key saved</span>
                            @endif
                        </span>
                        @if(in_array($provider, $savedProviders, true))
                            <form method="POST" action="{{ route('ai.remove', $provider) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Remove personal key</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
