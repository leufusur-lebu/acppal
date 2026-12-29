<?php

namespace App\Http\Controllers;

use App\Enums\TipoDocumento;
use App\Models\Vehiculo;
use App\Models\VehiculoDocumento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Vehículos del proveedor que ingresó, con sus documentos.
 *
 * Usa formularios comunes y no Livewire: la ruta de subida de archivos de Livewire no
 * respeta APP_PREFIX, y en leufusur.com/ACPPAL las cargas llegarían a la app Leufusur.
 */
class VehiculoController extends Controller
{
    /** Tres archivos caben en el límite de 20 MB por envío de docker/nginx.conf. */
    private const MAXIMO_KB = 6 * 1024;

    public function index(Request $request): View
    {
        $proveedor = $request->user()->proveedor;

        return view('vehiculos.index', [
            'proveedor' => $proveedor,
            'vencidos' => $proveedor->documentosVencidosAl(now()),
            'vehiculos' => $proveedor->vehiculos()->with('documentos')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $proveedor = $request->user()->proveedor;
        $request->merge(['patente' => Vehiculo::normalizarPatente($request->string('patente')) ?? '']);

        $datos = $request->validate([
            'patente' => ['required', Rule::unique('vehiculos')->where('proveedor_id', $proveedor->id)],
            ...$this->reglasDocumentos(obligatorios: true),
        ], [
            'patente.required' => 'La patente no es válida. Escríbela sin el dígito verificador, por ejemplo BBCL23 o AB1234.',
            'patente.unique' => 'Ya ingresaste esta patente.',
        ]);

        $vehiculo = $proveedor->vehiculos()->make(['patente' => $datos['patente']]);
        $this->guardarDocumentos($vehiculo, $datos['documentos']);

        return to_route('vehiculos.index')->with('estado', "Vehículo {$vehiculo->patente} ingresado. Queda pendiente de aprobación por la Administración del puerto.");
    }

    /** Reemplaza uno o más documentos: el vehículo vuelve a quedar pendiente. */
    public function update(Request $request, int $vehiculo): RedirectResponse
    {
        $vehiculo = $request->user()->proveedor->vehiculos()->findOrFail($vehiculo);
        // Cada vehículo tiene su propio formulario: los errores se muestran en el que corresponde
        $datos = $request->validateWithBag("vehiculo{$vehiculo->id}", $this->reglasDocumentos(obligatorios: false));
        $nuevos = array_filter($datos['documentos'] ?? [], fn (array $documento) => isset($documento['archivo']));

        if ($nuevos === []) {
            return to_route('vehiculos.index')->withErrors(['documentos' => 'Adjunta al menos un documento.'], "vehiculo{$vehiculo->id}");
        }

        $this->guardarDocumentos($vehiculo, $nuevos);

        return to_route('vehiculos.index')->with('estado', "Documentos de {$vehiculo->patente} actualizados. La Administración del puerto los revisará.");
    }

    public function destroy(Request $request, int $vehiculo): RedirectResponse
    {
        $vehiculo = $request->user()->proveedor->vehiculos()->with('documentos')->findOrFail($vehiculo);
        $rutas = $vehiculo->documentos->pluck('ruta')->all();
        $vehiculo->delete();
        Storage::disk(VehiculoDocumento::DISCO)->delete($rutas);

        return to_route('vehiculos.index')->with('estado', "Vehículo {$vehiculo->patente} eliminado.");
    }

    /** Entrega el archivo a la empresa dueña, la Administración o la Capitanía. */
    public function documento(Request $request, VehiculoDocumento $documento): StreamedResponse
    {
        $usuario = $request->user();
        abort_unless($usuario->rol->veTodo() || ($usuario->can('proveedor') && $documento->vehiculo->proveedor_id === $usuario->proveedor_id), 403);

        $nombre = "{$documento->vehiculo->patente}-{$documento->tipo->value}.".pathinfo($documento->ruta, PATHINFO_EXTENSION);

        return Storage::disk(VehiculoDocumento::DISCO)->response($documento->ruta, $nombre, ['X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array<string, list<mixed>> */
    private function reglasDocumentos(bool $obligatorios): array
    {
        $reglas = [];

        foreach (TipoDocumento::cases() as $tipo) {
            $campo = "documentos.{$tipo->value}";
            $exigencia = fn (string $otro) => $obligatorios ? 'required' : "required_with:{$campo}.{$otro}";
            $reglas["{$campo}.archivo"] = [$exigencia('vence'), 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.self::MAXIMO_KB];
            $reglas["{$campo}.vence"] = [$exigencia('archivo'), 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'];
        }

        $reglas['documentos.sec.numero'] = [$obligatorios ? 'required' : 'required_with:documentos.sec.archivo', 'nullable', 'string', 'max:50'];

        return $reglas;
    }

    /** @param  array<string, array{archivo: UploadedFile, vence: string, numero?: ?string}>  $documentos */
    private function guardarDocumentos(Vehiculo $vehiculo, array $documentos): void
    {
        $disco = Storage::disk(VehiculoDocumento::DISCO);
        $nuevas = [];
        $reemplazadas = [];

        try {
            DB::transaction(function () use ($vehiculo, $documentos, &$nuevas, &$reemplazadas) {
                $vehiculo->dejarPendiente();

                foreach ($documentos as $tipo => $documento) {
                    $ruta = $documento['archivo']->store((string) $vehiculo->id, VehiculoDocumento::DISCO);
                    abort_if($ruta === false, 500, 'No se pudo guardar el archivo.');
                    $nuevas[] = $ruta;
                    $reemplazadas[] = $vehiculo->documentos()->where('tipo', $tipo)->value('ruta');
                    $vehiculo->documentos()->updateOrCreate(['tipo' => $tipo], [
                        'numero' => $documento['numero'] ?? null,
                        'vence' => $documento['vence'],
                        'ruta' => $ruta,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            $disco->delete($nuevas);

            throw $e;
        }

        $disco->delete(array_filter($reemplazadas));
    }
}
