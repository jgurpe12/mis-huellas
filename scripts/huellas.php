<?php
/*
 * Verificador de huellas (se ejecuta en GitHub, fuera del servidor del panel).
 * Calcula el sha256 de cada archivo del conector de WordPress de este repositorio y lo publica en huellas.json.
 * Las webs solo instalan lo que el panel les manda si su huella está en esa lista.
 * Aquí no hay nada secreto.
 */
$raiz = dirname(__DIR__);
$cfg = json_decode((string)file_get_contents($raiz . '/huellas-config.json'), true) ?: [];
$salida = $raiz . '/huellas.json';
$h = is_file($salida) ? (json_decode((string)file_get_contents($salida), true) ?: []) : [];
$h += ['formato' => 1, 'conector' => [], 'plugins' => [], 'envato_versiones' => []];
$h['politica'] = ['solo_lista_plugins' => !empty($cfg['solo_lista_plugins'])];

if (empty($cfg['panel_url']) || !str_starts_with((string)$cfg['panel_url'], 'https://') || str_contains((string)$cfg['panel_url'], 'PENDIENTE')) {
    echo "Aún no hay dirección real del panel (panel_url) en huellas-config.json: no se calcula nada todavía\n";
    exit(0);
}
if (empty($cfg['huellas_url'])) $cfg['huellas_url'] = 'https://raw.githubusercontent.com/jgurpe12/mis-huellas/main/huellas.json';

/** Texto de un archivo del conector sin lo que cambia en cada descarga (dirección del panel normalizada, claves de alta vacías). */
function normalizar(string $c): string
{
    $c = preg_replace("/define\\('PLANB_CLAVE_REGISTRO', '[^']*'\\);/", "define('PLANB_CLAVE_REGISTRO', '');", $c);
    $c = preg_replace("/define\\('PLANB_TOKEN_ALTA', '[^']*'\\);/", "define('PLANB_TOKEN_ALTA', '');", $c);
    return preg_replace_callback("/define\\('PLANB_PANEL_URL', '([^']*)'\\);/", fn($m) => "define('PLANB_PANEL_URL', '" . rtrim($m[1], '/') . "');", $c);
}

$dir = $raiz . '/conector/planb-conector';
$p = (string)@file_get_contents($dir . '/planb-conector.php');
if (!preg_match("/define\\('PLANB_CONECTOR_VERSION', '([0-9.]+)'\\)/", $p, $m)) { fwrite(STDERR, "No encuentro la versión del conector\n"); exit(1); }
$v = $m[1]; $arch = [];
foreach (scandir($dir) as $f) {
    if ($f[0] === '.' || is_dir($dir . '/' . $f)) continue;
    $c = (string)file_get_contents($dir . '/' . $f);
    if ($f === 'planb-conector.php') {
        $c = str_replace(['__PANEL_URL__', '__CLAVE_REGISTRO__', '__TOKEN_ALTA__', '__HUELLAS_URL__'], [$cfg['panel_url'], '', '', $cfg['huellas_url']], $c);
        $c = normalizar($c);
    }
    $arch[$f] = hash('sha256', $c);
}
ksort($arch);
if (($h['conector'][$v]['archivos'] ?? null) !== $arch) $h['conector'][$v] = ['archivos' => $arch, 'publicado' => gmdate('c')];
echo "Conector $v: " . count($arch) . " archivos\n";

foreach ($h['plugins'] as $s => $f) if (strtotime((string)$f) < time() - 548 * 86400) unset($h['plugins'][$s]);
ksort($h['conector'], SORT_NATURAL);
foreach (['conector', 'plugins', 'envato_versiones'] as $k) $h[$k] = (object)$h[$k];
file_put_contents($salida, json_encode($h, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
