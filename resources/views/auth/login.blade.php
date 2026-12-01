@extends('layouts.app')
@section('title', 'Masuk — Personal Finance Intelligence System')
@section('content')
<div class="min-h-screen flex items-center justify-center px-4 py-12 bg-slate-50">
    <div class="w-full max-w-md bg-white rounded-2xl border border-slate-200 shadow-sm p-8">
        <div class="mb-6">
            <span class="inline-block px-3 py-1 text-xs font-semibold tracking-wide uppercase rounded-full bg-slate-100 text-slate-700">
                Personal Finance Intelligence System
            </span>
            <h1 class="mt-3 text-2xl font-bold text-slate-900">Masuk ke Dashboard</h1>
            <p class="mt-1 text-sm text-slate-500">Sistem Kecerdasan Bisnis: Prediction, Optimization, & Adaptability untuk Keuangan Pribadi.</p>
        </div>

        @if ($errors->any())
            <div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-sm text-red-800">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login') }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
                <input type="email" name="email" value="{{ old('email') }}" required autofocus
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-slate-700">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Kata Sandi</label>
                <input type="password" name="password" required
                       class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-slate-700">
            </div>
            <div class="flex items-center justify-between text-sm">
                <label class="inline-flex items-center gap-2 text-slate-600">
                    <input type="checkbox" name="remember" class="rounded border-slate-300 text-slate-800">
                    <span>Ingat saya</span>
                </label>
            </div>
            <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-semibold text-sm transition">
                Masuk
            </button>
        </form>

        <p class="mt-6 text-center text-sm text-slate-500">
            Belum punya akun?
            <a href="{{ route('register') }}" class="font-semibold text-slate-800 hover:underline">Daftar sekarang</a>
        </p>
    </div>
</div>
@endsection
