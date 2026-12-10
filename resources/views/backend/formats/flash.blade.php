@if (session('status'))
    <div class="mb-6 bg-citilinkGreen text-citilinkDarkGreen p-4 rounded-lg shadow-sm border border-green-200 font-medium flex items-center gap-2 text-sm"><i class="fa-solid fa-circle-check"></i> {{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 font-medium flex items-center gap-2 text-sm"><i class="fa-solid fa-circle-exclamation"></i> {{ session('error') }}</div>
@endif
@if ($errors->any())
    <div class="mb-6 bg-red-50 text-red-700 p-4 rounded-lg border border-red-200 text-sm">
        @foreach ($errors->all() as $error)<p><i class="fa-solid fa-circle-exclamation mr-1"></i> {{ $error }}</p>@endforeach
    </div>
@endif
