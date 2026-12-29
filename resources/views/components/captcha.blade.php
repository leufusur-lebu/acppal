@props(['pregunta' => null])

@php($turnstileSiteKey = \App\Support\Captcha::usaTurnstile() ? config('services.turnstile.site_key') : null)

<div>
    @if ($turnstileSiteKey)
        <div wire:ignore
             x-data="{ widget: null }"
             x-init="
                const dibujar = () => { widget = turnstile.render($el, { sitekey: @js($turnstileSiteKey), language: 'es', callback: (token) => $wire.set('captcha', token, false) }) };
                window.turnstile ? dibujar() : document.addEventListener('turnstile-listo', dibujar, { once: true });
             "
             x-on:captcha-reiniciar.window="window.turnstile && turnstile.reset(widget)"></div>
        <script>window.acppalTurnstile = () => document.dispatchEvent(new Event('turnstile-listo'));</script>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?onload=acppalTurnstile&render=explicit" async defer></script>
    @else
        <x-input-label for="captcha" :value="'Verificación: '.$pregunta" />
        <x-text-input id="captcha" wire:model="captcha" inputmode="numeric" class="mt-1 block w-32" />
    @endif
    <x-input-error :messages="$errors->get('captcha')" class="mt-2" />
</div>
