/**
 * Campos de fecha con tres listas (resources/views/components/fecha-input.blade.php): al cambiar
 * día, mes o año se escribe AAAA-MM-DD en el campo oculto, o vacío si falta algo o la fecha no
 * existe (31 de febrero). Avisa con 'input' y 'change' para que Livewire y los formularios lo lean.
 */
export function armarFecha(dia, mes, anio) {
    const [d, m, a] = [dia, mes, anio].map(Number);

    if (!d || !m || !a) {
        return '';
    }

    const fecha = new Date(a, m - 1, d);

    if (fecha.getFullYear() !== a || fecha.getMonth() !== m - 1 || fecha.getDate() !== d) {
        return '';
    }

    return `${a}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

document.addEventListener('change', (evento) => {
    const lista = evento.target;
    const campo = lista instanceof HTMLSelectElement ? lista.closest('[data-campo-fecha]') : null;

    if (!campo) {
        return;
    }

    const parte = (p) => campo.querySelector(`select[data-parte="${p}"]`).value;
    const oculto = campo.querySelector('input[data-fecha]');
    const valor = armarFecha(parte('d'), parte('m'), parte('a'));
    const dia = campo.querySelector('select[data-parte="d"]');

    dia.setCustomValidity(valor === '' && parte('d') && parte('m') && parte('a') ? 'Esa fecha no existe.' : '');

    if (oculto.value !== valor) {
        oculto.value = valor;
        oculto.dispatchEvent(new Event('input', { bubbles: true }));
        oculto.dispatchEvent(new Event('change', { bubbles: true }));
    }
});
