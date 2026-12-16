<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center px-4 py-2.5 bg-citilinkDarkGreen border border-transparent rounded-lg font-semibold text-sm text-white hover:bg-[rgb(var(--ams-brand-deep2))] focus:bg-[rgb(var(--ams-brand-deep2))] active:bg-[#003d35] focus:outline-none focus:ring-2 focus:ring-citilinkGreen focus:ring-offset-2 shadow-md transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
