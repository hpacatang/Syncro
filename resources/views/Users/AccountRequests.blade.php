@extends('layouts.app')

@section('page-title', 'Account requests')
@section('page-subtitle', 'Review access requests from students')

@section('content')
<div class="container-fluid px-0 py-1">
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light align-middle text-nowrap syncro-table-head">
                    <tr>
                        <th class="ps-3">APPLICANT</th>
                        <th>USERNAME</th>
                        <th>EMAIL</th>
                        <th>ACCOUNT TYPE</th>
                        <th>SCHOOL / DEPARTMENT</th>
                        <th>VERIFICATION</th>
                        <th>REQUESTED</th>
                        <th class="pe-3 text-end">DECISION</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        <tr>
                            <td>{{ $user->displayName() }}</td>
                            <td><code>{{ $user->name }}</code></td>
                            <td>{{ $user->email }}</td>
                            <td><span class="badge bg-light text-dark border">{{ $user->roleLabel() }}</span></td>
                            <td>{{ $user->department?->displayName() ?? '—' }}</td>
                            <td>
                                @if($user->verification_document_path)
                                    <a
                                        href="{{ route('account-requests.verification-document', $user) }}"
                                        target="_blank"
                                        rel="noopener"
                                        aria-label="View school verification image for {{ $user->displayName() }}"
                                    >
                                        <img
                                            src="{{ route('account-requests.verification-document', $user) }}"
                                            alt="School affiliation document for {{ $user->displayName() }}"
                                            class="rounded border"
                                            width="72"
                                            height="52"
                                            style="object-fit: cover;"
                                            loading="lazy">
                                        <span class="visually-hidden">View verification image</span>
                                    </a>
                                @else
                                    <span class="text-muted">Not provided</span>
                                @endif
                            </td>
                            <td><x-formatted-date :at="$user->created_at" /></td>
                            <td class="text-end">
                                <form method="POST" action="{{ route('account-requests.approve', $user) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                </form>
                                <form method="POST" action="{{ route('account-requests.reject', $user) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">There are no pending account requests.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($users->hasPages())
            <div class="card-footer">{{ $users->links() }}</div>
        @endif
    </div>
</div>
@endsection
