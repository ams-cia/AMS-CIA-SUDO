@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border-gray-300 focus:border-citilinkDarkGreen focus:ring-citilinkGreen rounded-lg shadow-sm']) }}>
