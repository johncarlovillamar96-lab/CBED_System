@php
    $back = route('signup', request()->only('page', 'per_page'));
    $isOwnAccount = $selectedAccount->is(auth()->user());
    $roleLabel = $roles[$selectedAccount->role] ?? $selectedAccount->role;
    $fields = [
        'first_name' => ['First Name', $firstName, 'text', 127],
        'last_name' => ['Last Name', $lastName, 'text', 127],
        'email' => ['Email', $selectedAccount->email, 'email', 255],
    ];
@endphp

<dialog id="account-action" aria-labelledby="account-action-title" class="pf-dialog m-auto w-11/12 max-w-lg p-0">
    <header class="flex items-center justify-between gap-3 border-b border-slate-200 px-6 py-4">
        <h2 id="account-action-title" class="text-xl font-bold text-[#12345a]">{{ ucfirst($action) }} Account</h2>
        <a href="{{ $back }}" data-return-to-accounts aria-label="Close" class="cbed-close-button"><x-cbed-line-icon name="x" /></a>
    </header>

    @if ($action === 'view')
        <dl class="space-y-4 break-words p-6">
            <div><dt class="text-sm text-slate-500">Full Name</dt><dd class="font-semibold">{{ $selectedAccount->name }}</dd></div>
            <div><dt class="text-sm text-slate-500">Sex</dt><dd class="font-semibold">{{ \App\Models\User::SEX_OPTIONS[$selectedAccount->sex] ?? 'Not specified' }}</dd></div>
            <div><dt class="text-sm text-slate-500">Email</dt><dd class="font-semibold">{{ $selectedAccount->email }}</dd></div>
            <div><dt class="text-sm text-slate-500">Role</dt><dd class="font-semibold">{{ $roleLabel }}</dd></div>
            <div><dt class="text-sm text-slate-500">Status</dt><dd class="font-semibold">{{ $selectedAccount->is_active ? 'Active' : 'Deactivated' }}</dd></div>
        </dl>
    @elseif ($action === 'edit')
        <form method="POST" action="{{ route('signup.update', $selectedAccount, absolute: false) }}" class="signup-form space-y-4 p-4 sm:p-6">
            @csrf
            @method('PUT')
            @if ($errors->accountEdit->any())
                <ul role="alert" class="list-inside list-disc rounded-lg bg-red-50 p-3 text-sm text-red-800">
                    @foreach ($errors->accountEdit->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            @foreach ($fields as $field => [$label, $value, $type, $maxLength])
                <label class="pf-label">{{ $label }}
                    <input name="{{ $field }}" type="{{ $type }}" value="{{ $errors->accountEdit->any() && is_string(old($field)) ? old($field) : $value }}"
                           required maxlength="{{ $maxLength }}" class="pf-input">
                </label>
            @endforeach
            <label class="pf-label">Sex
                <select name="sex" class="pf-input">
                    <option value="">Not specified</option>
                    @foreach (\App\Models\User::SEX_OPTIONS as $value => $label)
                        <option value="{{ $value }}" @selected(($errors->accountEdit->any() ? old('sex') : $selectedAccount->sex) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            @if ($isOwnAccount)
                <p class="text-sm"><strong>Role</strong> {{ $roleLabel }}</p>
                <input type="hidden" name="role" value="{{ $selectedAccount->role }}">
            @else
                <label class="pf-label">Role
                    <select name="role" required class="pf-input">
                        @foreach ($roles as $value => $label)
                            <option value="{{ $value }}" @selected(($errors->accountEdit->any() ? old('role') : $selectedAccount->role) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="pf-label">Status
                    @php($active = (string) old('is_active', (int) $selectedAccount->is_active))
                    <select name="is_active" required class="pf-input">
                        <option value="1" @selected($active === '1')>Active</option>
                        <option value="0" @selected($active === '0')>Deactivated</option>
                    </select>
                </label>
            @endif
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                <a href="{{ $back }}" class="dash-button">Cancel</a>
                <button type="submit" class="dash-button pf-primary">Save Changes</button>
            </div>
        </form>
    @else
        <form method="POST" action="{{ route('signup.destroy', $selectedAccount, absolute: false) }}" class="signup-form space-y-4 p-4 sm:p-6">
            @csrf
            @method('DELETE')
            <p class="break-words">Delete <strong>{{ $selectedAccount->name }}</strong> ({{ $selectedAccount->email }})? This permanently removes the account.</p>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                <a href="{{ $back }}" autofocus class="dash-button">Cancel</a>
                <button type="submit" class="dash-button pf-danger">Delete Account</button>
            </div>
        </form>
    @endif
</dialog>
