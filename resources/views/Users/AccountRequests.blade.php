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
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#verificationPreviewModal"
                                        data-verification-url="{{ route('account-requests.verification-document', $user) }}"
                                        data-verification-name="{{ $user->displayName() }}"
                                    >
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>Preview image
                                    </button>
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

    <div class="modal fade" id="verificationPreviewModal" tabindex="-1" aria-labelledby="verificationPreviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title fw-semibold" id="verificationPreviewModalLabel">School verification</h5>
                        <div class="small text-muted" id="verificationPreviewApplicant"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close preview"></button>
                </div>
                <div class="modal-body text-center p-3 p-md-4">
                    <div id="verificationPreviewLoading" class="py-5 text-muted" role="status" aria-live="polite">
                        <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Loading image…
                    </div>
                    <img
                        id="verificationPreviewImage"
                        class="img-fluid rounded d-none"
                        alt=""
                        style="max-height: 75vh; object-fit: contain;">
                    <div id="verificationPreviewError" class="alert alert-danger d-none mb-0" role="alert">
                        The verification image could not be loaded. Close this window and try again.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        (() => {
            const modal = document.getElementById('verificationPreviewModal');
            const image = document.getElementById('verificationPreviewImage');
            const loading = document.getElementById('verificationPreviewLoading');
            const error = document.getElementById('verificationPreviewError');
            const applicant = document.getElementById('verificationPreviewApplicant');

            if (!modal || !image || !loading || !error || !applicant) return;

            modal.addEventListener('show.bs.modal', (event) => {
                const trigger = event.relatedTarget;
                const imageUrl = trigger?.dataset.verificationUrl;
                if (!imageUrl) {
                    loading.classList.add('d-none');
                    error.classList.remove('d-none');
                    return;
                }

                image.classList.add('d-none');
                error.classList.add('d-none');
                loading.classList.remove('d-none');
                applicant.textContent = trigger.dataset.verificationName || '';
                image.alt = 'School affiliation document for ' + applicant.textContent;
                image.onload = () => {
                    loading.classList.add('d-none');
                    image.classList.remove('d-none');
                };
                image.onerror = () => {
                    loading.classList.add('d-none');
                    error.classList.remove('d-none');
                };
                image.src = imageUrl;
            });

            modal.addEventListener('hidden.bs.modal', () => {
                image.onload = null;
                image.onerror = null;
                image.removeAttribute('src');
                image.classList.add('d-none');
                loading.classList.remove('d-none');
                error.classList.add('d-none');
                applicant.textContent = '';
            });
        })();
    </script>
@endpush
@endsection
