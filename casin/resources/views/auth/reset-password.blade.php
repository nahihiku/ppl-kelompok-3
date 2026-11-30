@extends('layouts.auth', [
    'title' => 'Atur Ulang Password',
    'heading' => 'Atur Ulang Kata Sandi',
    'subtitle' => 'Buat kata sandi baru yang kuat untuk akun CasIn.id Anda.',
])

@section('content')
    <form method="POST" action="{{ route('password.update') }}" class="auth-form">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <div class="field-group">
            <label for="email">Email</label>
            <div class="input-with-icon">
                <span class="input-icon-left" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="3" y="5" width="18" height="14" rx="2.5"></rect>
                        <path d="M3.5 6.5L12 13L20.5 6.5" stroke-linecap="round" stroke-linejoin="round"></path>
                    </svg>
                </span>
                <input
                    id="email"
                    name="email"
                    type="email"
                    value="{{ old('email', $email) }}"
                    autocomplete="email"
                    required
                    placeholder="Masukkan email terdaftar"
                    @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                >
            </div>
            @error('email') <p class="field-error" id="email-error">{{ $message }}</p> @enderror
        </div>

        <div class="field-group">
            <label for="password">Password Baru</label>
            <div class="input-with-icon">
                <span class="input-icon-left" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="5" y="11" width="14" height="10" rx="2.5"></rect>
                        <path d="M8 11V7C8 4.79086 9.79086 3 12 3C14.2091 3 16 4.79086 16 7V11" stroke-linecap="round"></path>
                    </svg>
                </span>
                <input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="new-password"
                    required
                    minlength="8"
                    placeholder="Minimal 8 karakter"
                    data-password-input
                    @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                >
                <button type="button" class="password-toggle-btn" aria-label="Tampilkan atau sembunyikan password" data-password-toggle>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M2 12C3.8 7.5 7.5 5 12 5C16.5 5 20.2 7.5 22 12C20.2 16.5 16.5 19 12 19C7.5 19 3.8 16.5 2 12Z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                </button>
            </div>
            @error('password') <p class="field-error" id="password-error">{{ $message }}</p> @enderror
        </div>

        <div class="field-group">
            <label for="password_confirmation">Konfirmasi Password Baru</label>
            <div class="input-with-icon">
                <span class="input-icon-left" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="5" y="11" width="14" height="10" rx="2.5"></rect>
                        <path d="M8 11V7C8 4.79086 9.79086 3 12 3C14.2091 3 16 4.79086 16 7V11" stroke-linecap="round"></path>
                    </svg>
                </span>
                <input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    autocomplete="new-password"
                    required
                    minlength="8"
                    placeholder="Ulangi password baru"
                >
            </div>
        </div>

        <button class="primary-button" type="submit">Simpan Kata Sandi Baru</button>
    </form>

    <p class="auth-switch"><a href="{{ route('login') }}">Kembali ke halaman Masuk</a></p>
@endsection
