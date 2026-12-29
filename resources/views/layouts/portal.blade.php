<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ config('app.name', 'ACPPAL') }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-gray-100 text-gray-900">
        <header class="bg-white shadow">
            <div class="max-w-4xl mx-auto px-4 py-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
                <a href="{{ route('portal.ingresar') }}" wire:navigate class="font-semibold">
                    ACPPAL <span class="font-normal text-gray-500">· Faenas de combustible, Puerto de Lebu</span>
                </a>
                <nav class="flex flex-wrap gap-x-5 gap-y-1 text-sm text-gray-500">
                    <a href="{{ route('proveedor.ingresar') }}" wire:navigate class="hover:text-gray-800">Ingreso proveedores</a>
                    <a href="{{ route('login') }}" class="hover:text-gray-800">Ingreso Capitanía y Administración</a>
                </nav>
            </div>
        </header>
        <main class="max-w-4xl mx-auto px-4 py-8">
            {{ $slot }}
        </main>
    </body>
</html>
