@extends('layouts.admin')

@section('title', 'Accounts')
@section('workspaceBodyClass', 'dashboard-workspace')

@include('partials.records-workspace-assets')

@section('content')
<div class="dashboard-workspace records-workspace breeding-workspace private-farmer-workspace space-y-5">
    @if (session('success'))
        <div class="records-notice" data-tone="success" role="status" x-data="{ open: true }" x-show="open">
            <x-cbed-line-icon name="check" />
            <div class="min-w-0 flex-1">
                <p class="font-semibold">{{ session('success') }}</p>
                @if (session('success_description')) <p>{{ session('success_description') }}</p> @endif
            </div>
            <button type="button" class="cbed-close-button" @click="open = false" aria-label="Dismiss notification"><x-cbed-line-icon name="x" /></button>
        </div>
    @endif

    @php
        $rowActions = [
            'view' => ['View details', 'fa-eye'],
            'edit' => ['Edit account', 'fa-pen-to-square'],
            'delete' => ['Delete account', 'fa-trash'],
        ];
    @endphp
    <x-breeding-page-header section="Administration" breadcrumb="Accounts" title="Accounts">
        <button type="button" id="open-account-signup" aria-haspopup="dialog" aria-controls="account-signup" class="dash-button pf-primary">
            <x-cbed-line-icon name="plus" /> Create Account
        </button>
    </x-breeding-page-header>

    <section aria-label="Account list" class="dash-card overflow-hidden">
        <div class="pf-table-scroll" role="region" aria-label="Accounts table" tabindex="0">
            <table data-mobile-table-disabled class="pf-table w-full min-w-[38rem] text-left text-sm">
                <thead class="text-xs uppercase tracking-wide">
                    <tr>
                        <th scope="col" class="pf-table-heading pf-pinned min-w-40">Full Name</th>
                        <th scope="col" class="pf-table-heading">Sex</th>
                        <th scope="col" class="pf-table-heading">Email</th>
                        <th scope="col" class="pf-table-heading">Role</th>
                        <th scope="col" class="pf-table-heading">Status</th>
                        <th scope="col" class="pf-table-heading">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($accounts as $account)
                        @php
                            $fullName = trim($account->first_name.' '.$account->last_name) ?: trim($account->name);
                        @endphp
                        <tr class="group hover:bg-slate-50">
                            <th scope="row" class="pf-pinned break-words font-semibold text-slate-900">{{ $fullName !== '' ? $fullName : 'Name not set' }}</th>
                            <td class="px-5 py-3">{{ \App\Models\User::SEX_OPTIONS[$account->sex] ?? '—' }}</td>
                            <td class="break-all px-5 py-3">{{ $account->email }}</td>
                            <td class="whitespace-nowrap px-5 py-3">{{ $roles[$account->role] ?? $account->role }}</td>
                            <td class="whitespace-nowrap px-5 py-3"><span class="breeding-badge {{ $account->is_active ? 'is-good' : 'is-neutral' }}">{{ $account->is_active ? 'Active' : 'Deactivated' }}</span></td>
                            <td class="whitespace-nowrap px-5 py-3">
                                <div class="flex items-center">
                                    @foreach ($rowActions as $option => [$label, $icon])
                                        @if ($option !== 'delete' || ! $account->is(auth()->user()))
                                            <a href="{{ route('signup', ['action' => $option, 'account' => $account->id] + request()->only('page', 'per_page')) }}"
                                               aria-label="{{ $label }} for {{ $fullName !== '' ? $fullName : $account->email }}" title="{{ $label }}"
                                               class="cbed-record-action cbed-record-action--{{ $option }}">
                                                <i class="fa-solid {{ $icon }}" aria-hidden="true"></i>
                                            </a>
                                        @endif
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="records-empty">No accounts on this page.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.server-table-pagination', ['paginator' => $accounts, 'filterParams' => []])
    </section>

    @if ($selectedAccount)
        @include('auth.account-action')
    @endif

    <dialog id="account-signup" aria-labelledby="account-signup-title" @if ($errors->signup->any()) data-reopen @endif
            class="pf-dialog m-auto w-11/12 max-w-2xl p-0">
        <div class="signup-brand flex items-center gap-3 px-4 py-3 sm:px-6">
            <x-carabao-header-logo :size="40" :badge="true" class="shrink-0" />
            <img src="{{ asset('images/da-pcc-nias-login.png') }}" alt="Department of Agriculture, Philippine Carabao Center–National Institute for Animal Sciences" width="1920" height="471" class="signup-agency-banner">
        </div>
        <header class="flex items-center justify-between gap-3 border-b px-4 py-4 sm:px-6">
            <h2 id="account-signup-title" class="text-xl font-bold text-[#12345a]">Create Account</h2>
            <button type="button" data-close-account-signup class="cbed-close-button" aria-label="Close"><x-cbed-line-icon name="x" /></button>
        </header>
        <form method="POST" action="{{ route('signup.store', absolute: false) }}" class="signup-form space-y-4 p-4 sm:p-6">
            @csrf
            @if ($errors->signup->any())
                <div class="records-notice" data-tone="error" role="alert" tabindex="-1" id="signup-validation">
                    <x-cbed-line-icon name="alert" />
                    <ul class="list-inside list-disc">
                        @foreach ($errors->signup->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="pf-label">First Name
                    <input name="first_name" value="{{ $errors->signup->any() && is_string(old('first_name')) ? old('first_name') : '' }}" class="pf-input" required maxlength="127" autocomplete="off" autofocus>
                </label>
                <label class="pf-label">Last Name
                    <input name="last_name" value="{{ $errors->signup->any() && is_string(old('last_name')) ? old('last_name') : '' }}" class="pf-input" required maxlength="127" autocomplete="off">
                </label>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="pf-label">Sex
                    <select name="sex" class="pf-input">
                        <option value="">Not specified</option>
                        @foreach (\App\Models\User::SEX_OPTIONS as $value => $label)
                            <option value="{{ $value }}" @selected($errors->signup->any() && old('sex') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="pf-label">Role
                    <select name="role" class="pf-input" required>
                        @foreach ($roles as $value => $label)
                            <option value="{{ $value }}" @selected(($errors->signup->any() ? old('role') : \App\Models\User::NON_ADMIN) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="pf-label">Email
                <input type="email" name="email" value="{{ $errors->signup->any() && is_string(old('email')) ? old('email') : '' }}" class="pf-input" required maxlength="255" autocomplete="off" @if ($errors->signup->has('email')) aria-invalid="true" aria-describedby="signup-validation" @endif>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="pf-label">Password
                    <x-password-input class="pf-input" aria-describedby="signup-password-hint" :aria-invalid="$errors->signup->has('password') ? 'true' : 'false'" required :minlength="\App\Models\User::MIN_PASSWORD_LENGTH" maxlength="72" autocomplete="new-password" />
                    <span id="signup-password-hint" class="mt-1 block text-xs font-normal text-slate-600">Use at least {{ \App\Models\User::MIN_PASSWORD_LENGTH }} characters.</span>
                </label>
                <label class="pf-label">Confirm password
                    <x-password-input class="pf-input" name="password_confirmation" required autocomplete="new-password" />
                </label>
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-4">
                <button type="button" data-close-account-signup class="dash-button">Cancel</button>
                <button type="submit" class="dash-button pf-primary">Create Account</button>
            </div>
        </form>
    </dialog>
</div>
@endsection

@push('scripts')
    <script src="/js/password-visibility.js" defer></script>
    <script>
        {
            const signupDialog = document.getElementById('account-signup');
            const signupButton = document.getElementById('open-account-signup');
            signupButton.addEventListener('click', () => signupDialog.showModal());
            signupDialog.querySelectorAll('[data-close-account-signup]').forEach(button => {
                button.addEventListener('click', () => signupDialog.close());
            });
            signupDialog.addEventListener('close', () => signupButton.focus());
            if (signupDialog.hasAttribute('data-reopen')) {
                signupDialog.showModal();
                signupDialog.querySelector('#signup-validation').focus();
            }
            const accountAction = document.getElementById('account-action');
            if (accountAction) {
                accountAction.addEventListener('close', () => {
                    window.location.assign(accountAction.querySelector('[data-return-to-accounts]').href);
                });
                accountAction.showModal();
            }
        }
    </script>
@endpush
