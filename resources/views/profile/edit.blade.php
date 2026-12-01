@extends('layouts.app')

@section('title', 'Profil & Pengaturan Mata Uang')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-[#1E293B]">Profil & Preferensi Akun</h1>
        <p class="text-sm text-[#64748B] mt-1">Kelola foto profil dari perangkat Anda, informasi akun, serta mata uang utama untuk konversi CSV asing.</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="bg-white border border-[#E2E8F0] rounded-2xl p-5">
            <p class="text-xs font-medium text-[#64748B]">Total Dataset CSV Tersimpan</p>
            <p class="text-2xl font-semibold text-[#1E293B] mt-1">{{ $stats['histories'] }} File</p>
        </div>
        <div class="bg-white border border-[#E2E8F0] rounded-2xl p-5">
            <p class="text-xs font-medium text-[#64748B]">Total Baris Transaksi Teranalisis</p>
            <p class="text-2xl font-semibold text-[#1E293B] mt-1">{{ number_format($stats['transactions']) }} Baris</p>
        </div>
    </div>

    <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="bg-white border border-[#E2E8F0] rounded-2xl p-6 sm:p-8 space-y-6">
        @csrf
        @method('PUT')

        <div class="flex flex-col sm:flex-row sm:items-center gap-5 pb-6 border-b border-[#E2E8F0]">
            @if($user->avatar_url)
                <img id="avatarPreview" src="{{ $user->avatar_url }}" alt="Foto Profil" class="w-20 h-20 rounded-full object-cover border border-[#CBD5E1]">
            @else
                <div id="avatarFallback" class="w-20 h-20 rounded-full bg-[#F1F5F9] text-[#334155] flex items-center justify-center text-xl font-semibold border border-[#CBD5E1]">
                    {{ strtoupper(substr($user->name, 0, 2)) }}
                </div>
                <img id="avatarPreview" src="" alt="Preview" class="w-20 h-20 rounded-full object-cover border border-[#CBD5E1] hidden">
            @endif

            <div class="space-y-2">
                <label class="block text-sm font-medium text-[#1E293B]">Foto Profil dari Perangkat</label>
                <input type="file" name="avatar" id="avatarInput" accept="image/png,image/jpeg,image/webp"
                       class="block text-sm text-[#64748B] file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border file:border-[#CBD5E1] file:text-xs file:font-medium file:bg-[#F8FAFC] file:text-[#334155] hover:file:bg-[#F1F5F9]">
                <p class="text-xs text-[#64748B]">Format JPG, PNG, atau WEBP maksimal 4 MB.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-[#334155] mb-1.5">Nama Lengkap</label>
                <input type="text" name="name" value="{{ old('name', $user->name) }}" required
                       class="w-full rounded-xl border border-[#CBD5E1] px-3.5 py-2.5 text-sm text-[#1E293B]">
            </div>

            <div>
                <label class="block text-sm font-medium text-[#334155] mb-1.5">Alamat Email</label>
                <input type="email" name="email" value="{{ old('email', $user->email) }}" required
                       class="w-full rounded-xl border border-[#CBD5E1] px-3.5 py-2.5 text-sm text-[#1E293B]">
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-[#334155] mb-1.5">Pengaturan Mata Uang Utama</label>
            <select name="preferred_currency" class="w-full rounded-xl border border-[#CBD5E1] bg-white px-3.5 py-2.5 text-sm text-[#1E293B]">
                @foreach($currencies as $code => $label)
                    <option value="{{ $code }}" {{ $user->preferred_currency === $code ? 'selected' : '' }}>
                        {{ $code }} — {{ $label }}
                    </option>
                @endforeach
            </select>
            <p class="text-xs text-[#64748B] mt-1.5">
                Jika file CSV yang Anda unggah berisi transaksi dalam mata uang asing (misalnya USD atau SGD), sistem akan otomatis mengonversinya ke mata uang pilihan ini.
            </p>
        </div>

        <div class="pt-4 border-t border-[#E2E8F0] grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-[#334155] mb-1.5">Kata Sandi Baru (Opsional)</label>
                <input type="password" name="password" placeholder="Kosongkan jika tidak diubah"
                       class="w-full rounded-xl border border-[#CBD5E1] px-3.5 py-2.5 text-sm text-[#1E293B]">
            </div>

            <div>
                <label class="block text-sm font-medium text-[#334155] mb-1.5">Ulangi Kata Sandi Baru</label>
                <input type="password" name="password_confirmation" placeholder="Ulangi kata sandi baru"
                       class="w-full rounded-xl border border-[#CBD5E1] px-3.5 py-2.5 text-sm text-[#1E293B]">
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="rounded-xl bg-[#334155] hover:bg-[#1E293B] text-white text-sm font-medium px-6 py-2.5 transition">
                Simpan Perubahan
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.getElementById('avatarInput')?.addEventListener('change', function (e) {
    const file = e.target.files[0];
    if (!file) return;
    const preview = document.getElementById('avatarPreview');
    const fallback = document.getElementById('avatarFallback');
    preview.src = URL.createObjectURL(file);
    preview.classList.remove('hidden');
    if (fallback) fallback.classList.add('hidden');
});
</script>
@endpush
