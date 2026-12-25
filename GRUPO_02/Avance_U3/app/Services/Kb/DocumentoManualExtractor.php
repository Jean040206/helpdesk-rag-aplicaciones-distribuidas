<?php

namespace App\Services\Kb;

use Illuminate\Support\Str;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Throwable;

class DocumentoManualExtractor
{
    public const MAX_CARACTERES_FRAGMENTO = 9000;

    public function extraer(string $ruta, string $extension): string
    {
        $extension = strtolower($extension);

        if ($extension === 'md') {
            $contenido = @file_get_contents($ruta);

            if ($contenido === false) {
                throw new RuntimeException('No se pudo leer el archivo Markdown.');
            }

            $contenido = $this->normalizarTexto($contenido);
        } elseif ($extension === 'pdf') {
            $firma = @file_get_contents($ruta, false, null, 0, 5);

            if ($firma !== '%PDF-') {
                throw new RuntimeException('El archivo no es un PDF válido.');
            }

            try {
                $parser = new Parser;
                $documento = $parser->parseFile($ruta);
                $contenido = $this->normalizarTexto($documento->getText());
            } catch (Throwable) {
                throw new RuntimeException(
                    'No se pudo extraer texto del PDF. Verifique que no esté dañado ni sea un PDF escaneado (sin OCR).'
                );
            }
        } else {
            throw new RuntimeException('Formato no soportado. Use PDF o Markdown (.md).');
        }

        $contenido = trim($contenido);

        if (mb_strlen($contenido) < 20) {
            throw new RuntimeException(
                'El documento no contiene texto suficiente para importar. Si es un PDF escaneado, no se puede extraer sin OCR.'
            );
        }

        return $contenido;
    }

    public function tituloSugerido(string $texto, string $extension, string $nombreArchivo): string
    {
        if (strtolower($extension) === 'md' && preg_match('/^#\s+(.+)$/m', $texto, $coincidencia) === 1) {
            $titulo = trim($coincidencia[1]);
            if ($titulo !== '') {
                return Str::limit($titulo, 150, '');
            }
        }

        $base = pathinfo($nombreArchivo, PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[_-]+/', ' ', $base));

        return $base !== '' ? Str::limit(Str::title($base), 150, '') : 'Manual importado';
    }

    public function palabrasClaveSugeridas(string $titulo): string
    {
        $texto = mb_strtolower((string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $titulo));
        $palabras = collect(preg_split('/\s+/u', trim($texto)) ?: [])
            ->filter(fn (string $palabra) => mb_strlen($palabra) >= 3)
            ->unique()
            ->take(10)
            ->implode(' ');

        return Str::limit($palabras !== '' ? $palabras : 'manual importado', 200, '');
    }

    /**
     * @return list<array{titulo: string, contenido: string}>
     */
    public function fragmentar(string $texto, string $extension, string $tituloBase): array
    {
        $texto = $this->normalizarTexto($texto);
        $tituloBase = Str::limit(trim($tituloBase) !== '' ? trim($tituloBase) : 'Manual importado', 150, '');

        if (strtolower($extension) === 'md') {
            $porSecciones = $this->fragmentosMarkdown($texto, $tituloBase);
            if ($porSecciones !== []) {
                return $porSecciones;
            }
        }

        $bloques = $this->partirEnBloques($texto, self::MAX_CARACTERES_FRAGMENTO);
        $total = count($bloques);
        $fragmentos = [];

        foreach ($bloques as $indice => $bloque) {
            $titulo = $total > 1
                ? $tituloBase.' (parte '.($indice + 1).')'
                : $tituloBase;

            $fragmentos[] = [
                'titulo' => Str::limit($titulo, 180, ''),
                'contenido' => $bloque,
            ];
        }

        return $fragmentos;
    }

    private function normalizarTexto(string $texto): string
    {
        $texto = str_replace(["\r\n", "\r"], "\n", $texto);
        $texto = preg_replace('/[ \t]+\n/u', "\n", $texto) ?? $texto;
        $texto = preg_replace("/\n{3,}/u", "\n\n", $texto) ?? $texto;

        return trim($texto);
    }

    /**
     * @return list<array{titulo: string, contenido: string}>
     */
    private function fragmentosMarkdown(string $texto, string $tituloBase): array
    {
        $cuerpo = preg_replace('/^#\s+.*\n?/mu', '', $texto, 1) ?? $texto;
        $cuerpo = trim($cuerpo);

        if ($cuerpo === '' || preg_match('/^##\s+/mu', $cuerpo) !== 1) {
            $intro = $this->partirEnBloques($cuerpo, self::MAX_CARACTERES_FRAGMENTO);
            if ($intro === []) {
                return [];
            }

            $fragmentos = [];
            $total = count($intro);
            foreach ($intro as $indice => $bloque) {
                $titulo = $total > 1
                    ? $tituloBase.' (parte '.($indice + 1).')'
                    : $tituloBase;
                $fragmentos[] = [
                    'titulo' => Str::limit($titulo, 180, ''),
                    'contenido' => $bloque,
                ];
            }

            return $fragmentos;
        }

        $secciones = preg_split('/^##\s+/mu', $cuerpo) ?: [];
        $intro = trim((string) array_shift($secciones));
        $fragmentos = [];

        if ($intro !== '') {
            foreach ($this->partirEnBloques($intro, self::MAX_CARACTERES_FRAGMENTO) as $indice => $bloque) {
                $fragmentos[] = [
                    'titulo' => Str::limit($tituloBase.' (Introducción'.($indice > 0 ? ' cont.' : '').')', 180, ''),
                    'contenido' => $bloque,
                ];
            }
        }

        foreach ($secciones as $seccion) {
            $seccion = trim($seccion);
            if ($seccion === '') {
                continue;
            }

            $lineas = explode("\n", $seccion, 2);
            $tituloSeccion = trim($lineas[0]);
            $contenido = trim($lineas[1] ?? '');

            if ($contenido === '') {
                $contenido = $tituloSeccion;
            } else {
                $contenido = $tituloSeccion."\n\n".$contenido;
            }

            foreach ($this->partirEnBloques($contenido, self::MAX_CARACTERES_FRAGMENTO) as $indice => $bloque) {
                $sufijo = $indice > 0 ? ' (cont.)' : '';
                $titulo = trim($tituloBase.' — '.$tituloSeccion.$sufijo);
                $fragmentos[] = [
                    'titulo' => Str::limit($titulo, 180, ''),
                    'contenido' => $bloque,
                ];
            }
        }

        return $fragmentos;
    }

    /**
     * @return list<string>
     */
    private function partirEnBloques(string $texto, int $maximo): array
    {
        $texto = trim($texto);
        if ($texto === '') {
            return [];
        }

        $parrafos = preg_split('/\n\s*\n/u', $texto) ?: [$texto];
        $bloques = [];
        $actual = '';

        foreach ($parrafos as $parrafo) {
            $parrafo = trim($parrafo);
            if ($parrafo === '') {
                continue;
            }

            $piezas = mb_strlen($parrafo) > $maximo
                ? $this->dividirParrafoLargo($parrafo, $maximo)
                : [$parrafo];

            foreach ($piezas as $pieza) {
                $candidato = $actual === '' ? $pieza : $actual."\n\n".$pieza;

                if (mb_strlen($candidato) > $maximo && $actual !== '') {
                    $bloques[] = $actual;
                    $actual = $pieza;
                } else {
                    $actual = $candidato;
                }
            }
        }

        if ($actual !== '') {
            $bloques[] = $actual;
        }

        return $bloques;
    }

    /**
     * @return list<string>
     */
    private function dividirParrafoLargo(string $parrafo, int $maximo): array
    {
        $piezas = [];
        $resto = trim($parrafo);

        while (mb_strlen($resto) > $maximo) {
            $corte = mb_substr($resto, 0, $maximo);
            $espacio = mb_strrpos($corte, ' ');

            if ($espacio !== false && $espacio > (int) ($maximo * 0.6)) {
                $corte = mb_substr($corte, 0, $espacio);
            }

            $corte = trim($corte);
            if ($corte === '') {
                break;
            }

            $piezas[] = $corte;
            $resto = trim(mb_substr($resto, mb_strlen($corte)));
        }

        if ($resto !== '') {
            $piezas[] = $resto;
        }

        return $piezas;
    }
}
