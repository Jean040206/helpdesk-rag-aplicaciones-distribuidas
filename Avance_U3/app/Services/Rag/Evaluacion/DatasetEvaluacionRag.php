<?php

namespace App\Services\Rag\Evaluacion;

use InvalidArgumentException;
use JsonException;

/**
 * Carga y valida el conjunto de evaluación sintético de U3 y su corpus.
 */
class DatasetEvaluacionRag
{
    public const VERSION_CASOS = '1.0.0';

    public const VERSION_CORPUS = '1.0.0';

    public const SERVICIOS = [
        'SRV-SIS' => 'Sistemas Institucionales',
        'SRV-COR' => 'Cuentas de Usuario y Correo',
        'SRV-RED' => 'Redes y Conectividad',
        'SRV-EQU' => 'Equipos Informáticos',
        'SRV-SW' => 'Software y Licencias',
        'SRV-IMP' => 'Impresoras y Periféricos',
    ];

    public const CATEGORIAS_POR_SERVICIO = [
        'SRV-SIS' => 'Acceso y Credenciales Incorrectas',
        'SRV-COR' => 'Sincronización y Bloqueo de Correo',
        'SRV-RED' => 'Caída de Conectividad / Sin Internet',
        'SRV-EQU' => 'Falla de Hardware / No Enciende',
        'SRV-SW' => 'Instalación o Error de Software',
        'SRV-IMP' => 'Atasco o Desconfiguración de Impresora',
    ];

    public const PRIORIDADES = ['Baja', 'Media', 'Alta', 'Crítica'];

    public const DIFICULTADES = ['facil', 'media', 'dificil'];

    public function rutaCasos(): string
    {
        return database_path('data/evaluacion_rag/casos_v1.json');
    }

    public function rutaCorpus(): string
    {
        return database_path('data/evaluacion_rag/corpus_v1.json');
    }

    public function hashCorpus(?string $rutaCorpus = null): string
    {
        $ruta = $rutaCorpus ?? $this->rutaCorpus();

        if (! is_file($ruta)) {
            throw new InvalidArgumentException("No existe el corpus de evaluación: {$ruta}");
        }

        return hash_file('sha256', $ruta);
    }

    /**
     * @return array<string, mixed>
     */
    public function cargarCorpus(?string $ruta = null): array
    {
        return $this->decodificar($ruta ?? $this->rutaCorpus(), 'corpus');
    }

    /**
     * @return array<string, mixed>
     */
    public function cargarCasos(?string $ruta = null): array
    {
        return $this->decodificar($ruta ?? $this->rutaCasos(), 'casos');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function casos(?string $rutaCasos = null): array
    {
        /** @var list<array<string, mixed>> $casos */
        $casos = $this->cargarCasos($rutaCasos)['casos'];

        return $casos;
    }

    /**
     * Valida estructura, estratificación y coherencia entre casos y corpus.
     *
     * @return array{version: string, corpus_version: string, corpus_sha256: string, casos: int, articulos: int}
     */
    public function validar(?string $rutaCasos = null, ?string $rutaCorpus = null): array
    {
        $rutaCasos ??= $this->rutaCasos();
        $rutaCorpus ??= $this->rutaCorpus();

        $corpus = $this->cargarCorpus($rutaCorpus);
        $datos = $this->cargarCasos($rutaCasos);

        $errores = [];

        if (($corpus['version'] ?? null) !== self::VERSION_CORPUS) {
            $errores[] = 'La versión del corpus no coincide con la versión esperada.';
        }

        if (($datos['version'] ?? null) !== self::VERSION_CASOS) {
            $errores[] = 'La versión del conjunto de casos no coincide con la versión esperada.';
        }

        if (($datos['corpus_version'] ?? null) !== ($corpus['version'] ?? null)) {
            $errores[] = 'La versión de corpus referenciada por los casos no coincide.';
        }

        if (! is_string($datos['corpus_sha256'] ?? null)
            || ! hash_equals($this->hashCorpus($rutaCorpus), $datos['corpus_sha256'])) {
            $errores[] = 'El hash SHA-256 del corpus no coincide con el declarado en los casos.';
        }

        $articulos = [];
        $articulosPorServicio = array_fill_keys(array_keys(self::SERVICIOS), 0);

        foreach (($corpus['articulos'] ?? []) as $indice => $articulo) {
            $codigo = (string) ($articulo['codigo_articulo'] ?? '');

            if ($codigo === '' || isset($articulos[$codigo])) {
                $errores[] = "Artículo de corpus inválido o duplicado en la posición {$indice}.";

                continue;
            }

            $servicio = (string) ($articulo['servicio_codigo'] ?? '');
            $categoria = (string) ($articulo['categoria'] ?? '');

            if (! isset(self::SERVICIOS[$servicio])) {
                $errores[] = "El artículo {$codigo} referencia un servicio desconocido: {$servicio}.";
            } else {
                $articulosPorServicio[$servicio]++;

                if (self::CATEGORIAS_POR_SERVICIO[$servicio] !== $categoria) {
                    $errores[] = "El artículo {$codigo} no corresponde a la categoría de su servicio.";
                }
            }

            foreach (['titulo', 'sintomas_problema', 'pasos_solucion', 'palabras_clave'] as $campo) {
                if (! is_string($articulo[$campo] ?? null) || trim($articulo[$campo]) === '') {
                    $errores[] = "El artículo {$codigo} no tiene el campo obligatorio «{$campo}».";
                }
            }

            $articulos[$codigo] = $articulo;
        }

        foreach ($articulosPorServicio as $servicio => $cantidad) {
            if ($cantidad !== 3) {
                $errores[] = "El corpus debe tener 3 artículos para {$servicio}; tiene {$cantidad}.";
            }
        }

        $ids = [];
        $casosPorServicio = array_fill_keys(array_keys(self::SERVICIOS), 0);
        $casosPorPrioridad = array_fill_keys(self::PRIORIDADES, 0);
        $casosPorDificultad = array_fill_keys(self::DIFICULTADES, 0);

        foreach (($datos['casos'] ?? []) as $indice => $caso) {
            $id = (string) ($caso['id'] ?? '');

            if ($id === '' || isset($ids[$id])) {
                $errores[] = "Caso inválido o duplicado en la posición {$indice}.";

                continue;
            }

            $ids[$id] = true;
            $servicio = (string) ($caso['servicio_codigo'] ?? '');
            $categoria = (string) ($caso['categoria_esperada'] ?? '');
            $prioridad = (string) ($caso['prioridad_esperada'] ?? '');
            $dificultad = (string) ($caso['dificultad'] ?? '');

            if (! isset(self::SERVICIOS[$servicio])) {
                $errores[] = "El caso {$id} referencia un servicio desconocido: {$servicio}.";
            } else {
                $casosPorServicio[$servicio]++;

                if (self::CATEGORIAS_POR_SERVICIO[$servicio] !== $categoria) {
                    $errores[] = "El caso {$id} no corresponde a la categoría de su servicio.";
                }
            }

            if (! in_array($prioridad, self::PRIORIDADES, true)) {
                $errores[] = "El caso {$id} tiene una prioridad no válida: {$prioridad}.";
            } else {
                $casosPorPrioridad[$prioridad]++;
            }

            if (! in_array($dificultad, self::DIFICULTADES, true)) {
                $errores[] = "El caso {$id} tiene una dificultad no válida: {$dificultad}.";
            } else {
                $casosPorDificultad[$dificultad]++;
            }

            foreach (['asunto', 'descripcion'] as $campo) {
                if (! is_string($caso[$campo] ?? null) || trim($caso[$campo]) === '') {
                    $errores[] = "El caso {$id} no tiene el campo obligatorio «{$campo}».";
                }
            }

            $relevantes = $caso['articulos_relevantes'] ?? null;

            if (! is_array($relevantes) || $relevantes === []) {
                $errores[] = "El caso {$id} debe declarar al menos un artículo relevante.";

                continue;
            }

            if (count($relevantes) !== count(array_unique($relevantes))) {
                $errores[] = "El caso {$id} repite artículos relevantes.";
            }

            foreach ($relevantes as $codigoRelevante) {
                if (! is_string($codigoRelevante) || ! isset($articulos[$codigoRelevante])) {
                    $errores[] = "El caso {$id} referencia un artículo inexistente: {$codigoRelevante}.";

                    continue;
                }

                if (($articulos[$codigoRelevante]['servicio_codigo'] ?? null) !== $servicio) {
                    $errores[] = "El caso {$id} referencia un artículo de otro servicio: {$codigoRelevante}.";
                }
            }

            $puntosClave = $caso['puntos_clave'] ?? null;

            if (! is_array($puntosClave) || $puntosClave === []) {
                $errores[] = "El caso {$id} debe declarar puntos clave de la respuesta esperada.";
            }
        }

        if (count($ids) !== 30) {
            $errores[] = 'El conjunto debe contener exactamente 30 casos; contiene '.count($ids).'.';
        }

        foreach ($casosPorServicio as $servicio => $cantidad) {
            if ($cantidad !== 5) {
                $errores[] = "El conjunto debe tener 5 casos para {$servicio}; tiene {$cantidad}.";
            }
        }

        if ($errores !== []) {
            throw new InvalidArgumentException("Dataset de evaluación inválido:\n- ".implode("\n- ", $errores));
        }

        return [
            'version' => (string) $datos['version'],
            'corpus_version' => (string) $corpus['version'],
            'corpus_sha256' => $this->hashCorpus($rutaCorpus),
            'casos' => count($ids),
            'articulos' => count($articulos),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodificar(string $ruta, string $nombre): array
    {
        if (! is_file($ruta)) {
            throw new InvalidArgumentException("No existe el archivo de {$nombre}: {$ruta}");
        }

        try {
            $datos = json_decode((string) file_get_contents($ruta), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException("JSON inválido en {$ruta}: {$exception->getMessage()}", 0, $exception);
        }

        if (! is_array($datos)) {
            throw new InvalidArgumentException("El archivo de {$nombre} debe contener un objeto JSON.");
        }

        return $datos;
    }
}
