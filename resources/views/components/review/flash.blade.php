{{-- Pesan hasil aksi di bawah bilah atas ruang kerja review --}}
@if (session('status'))
    <p class="rvw-flash is-ok"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</p>
@endif
@if (session('error'))
    <p class="rvw-flash is-bad"><i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}</p>
@endif
@foreach ($errors->all() as $error)
    <p class="rvw-flash is-bad"><i class="fa-solid fa-circle-exclamation"></i> {{ $error }}</p>
@endforeach
