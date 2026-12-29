/** Da formato 12.345.678-5 a lo escrito: puntos y guion antes del dígito verificador. */
export function formatearRut(valor) {
    const limpio = valor
        .toUpperCase()
        .replace(/[^0-9K]/g, '')
        .replace(/K(?=.)/g, '') // la K solo puede ser dígito verificador
        .slice(0, 9);

    if (limpio.length < 2) {
        return limpio;
    }

    const numero = limpio.slice(0, -1).replace(/\B(?=(\d{3})+$)/g, '.');

    return `${numero}-${limpio.slice(-1)}`;
}

/**
 * Todo campo con data-rut se formatea mientras se escribe. Escucha en la fase de captura para
 * que Livewire lea el valor ya formateado, y en document para que siga activo con wire:navigate.
 */
document.addEventListener('input', (evento) => {
    const campo = evento.target;

    if (!(campo instanceof HTMLInputElement) || !campo.hasAttribute('data-rut') || evento.isComposing) {
        return;
    }

    const formateado = formatearRut(campo.value);

    if (formateado === campo.value) {
        return;
    }

    // Mantiene el cursor detrás del mismo carácter al corregir en medio del RUT
    const despues = campo.value.slice(campo.selectionStart ?? campo.value.length).replace(/[^0-9kK]/g, '').length;
    let cursor = formateado.length;

    for (let restantes = despues; restantes > 0 && cursor > 0; cursor--) {
        if (/[0-9K]/.test(formateado[cursor - 1])) {
            restantes--;
        }
    }

    campo.value = formateado;
    campo.setSelectionRange(cursor, cursor);
}, true);
