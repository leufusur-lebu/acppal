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

/** Comprueba el dígito verificador (módulo 11), igual que App\Rules\RutValido. */
export function rutValido(valor) {
    const limpio = valor.toUpperCase().replace(/[^0-9K]/g, '');

    if (!/^0*[1-9]\d*[0-9K]$/.test(limpio) || limpio.length > 9) {
        return false;
    }

    const suma = [...limpio.slice(0, -1)]
        .reverse()
        .reduce((total, digito, i) => total + Number(digito) * (2 + (i % 6)), 0);
    const resto = 11 - (suma % 11);

    return limpio.slice(-1) === (resto === 11 ? '0' : resto === 10 ? 'K' : String(resto));
}

/** Muestra u oculta el aviso del campo. Un campo vacío no se marca: eso se revisa al enviar. */
function revisar(campo) {
    const valido = campo.value.trim() === '' || rutValido(campo.value);
    const aviso = document.getElementById(`${campo.id}-alerta`);

    campo.setAttribute('aria-invalid', String(!valido));

    if (aviso) {
        aviso.textContent = valido ? '' : 'El RUT no es válido. Revisa el número y el dígito verificador.';
    }

    return valido;
}

const esCampoRut = (elemento) => elemento instanceof HTMLInputElement && elemento.hasAttribute('data-rut');

/**
 * Todo campo con data-rut se formatea mientras se escribe. Escucha en la fase de captura para
 * que Livewire lea el valor ya formateado, y en document para que siga activo con wire:navigate.
 */
document.addEventListener('input', (evento) => {
    const campo = evento.target;

    if (!esCampoRut(campo) || evento.isComposing) {
        return;
    }

    formatear(campo);

    // Con el aviso a la vista, desaparece apenas se corrige
    if (campo.getAttribute('aria-invalid') === 'true' || document.getElementById(`${campo.id}-alerta`)?.textContent) {
        revisar(campo);
    }
}, true);

// Al pasar al siguiente campo se avisa de inmediato
document.addEventListener('focusout', (evento) => {
    if (esCampoRut(evento.target)) {
        revisar(evento.target);
    }
}, true);

// Si se envía con Enter sin salir del campo, se avisa igual y no se envía
document.addEventListener('submit', (evento) => {
    const invalidos = [...evento.target.querySelectorAll('input[data-rut]')].filter((campo) => !revisar(campo));

    if (invalidos.length > 0) {
        evento.preventDefault();
        evento.stopImmediatePropagation();
        invalidos[0].focus();
    }
}, true);

function formatear(campo) {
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
}

// Cuando Livewire cambia el valor (por ejemplo al abrir otro proveedor), el aviso anterior ya no corresponde
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ succeed }) => succeed(() => setTimeout(() => {
        document.querySelectorAll('input[data-rut]').forEach((campo) => {
            if (document.getElementById(`${campo.id}-alerta`)?.textContent) {
                revisar(campo);
            }
        });
    })));
});
