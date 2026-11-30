@extends('layouts.auth', [
    'title' => 'Lupa Password',
    'heading' => 'Lupa Kata Sandi',
    'subtitle' => 'Masukkan alamat email akun CasIn.id Anda untuk menerima instruksi atur ulang kata sandi.',
])

@section('content')
    <form method="POST" action="{{ route('password.email') }}" class="auth-form">
        @csrf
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
                    value="{{ old('email') }}"
                    autocomplete="email"
                    required
                    autofocus
                    placeholder="Masukkan email terdaftar"
                    @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                >
            </div>
            @error('email') <p class="field-error" id="email-error">{{ $message }}</p> @enderror
        </div>

        <button class="primary-button" type="submit">Kirim Tautan Reset Password</button>
    </form>

    <p class="auth-switch">Ingat kata sandi Anda? <a href="{{ route('login') }}">Kembali Masuk</a></p>
@endsection
