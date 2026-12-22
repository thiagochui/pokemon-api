<?php
// ============================================================
// Pokédex - teste simples em PHP usando https://pokeapi.co
// Não precisa de chave de API.
// ============================================================
const API         = 'https://pokeapi.co/api/v2';
const POR_PAGINA  = 20;
const CACHE_LISTA = 86400;      // lista de nomes: 24 horas
const CACHE_ITEM  = 604800;     // detalhes de cada Pokémon: 7 dias

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function cacheDir(): string {
    $dir = __DIR__ . '/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir;
}

// Busca uma URL com cache em arquivo. Retorna array ou null em caso de erro.
function getJson(string $url, int $ttl): ?array {
    $file = cacheDir() . '/' . md5($url) . '.json';
    if (is_file($file) && (time() - filemtime($file)) < $ttl) {
        return json_decode(file_get_contents($file), true);
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $code !== 200) return null;
    @file_put_contents($file, $resp);
    return json_decode($resp, true);
}

// Busca vários Pokémon em paralelo (curl_multi), usando cache quando possível.
function getDetalhes(array $urls): array {
    $resultado = [];
    $pendentes = [];
    foreach ($urls as $url) {
        $file = cacheDir() . '/' . md5($url) . '.json';
        if (is_file($file) && (time() - filemtime($file)) < CACHE_ITEM) {
            $resultado[$url] = json_decode(file_get_contents($file), true);
        } else {
            $pendentes[] = $url;
        }
    }
    if ($pendentes) {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($pendentes as $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
            curl_multi_add_handle($mh, $ch);
            $handles[$url] = $ch;
        }
        do {
            curl_multi_exec($mh, $ativos);
            if ($ativos) curl_multi_select($mh);
        } while ($ativos);
        foreach ($handles as $url => $ch) {
            $resp = curl_multi_getcontent($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($code === 200 && $resp) {
                @file_put_contents(cacheDir() . '/' . md5($url) . '.json', $resp);
                $resultado[$url] = json_decode($resp, true);
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
    }
    return $resultado;
}

$cores = [
    'normal'=>'#a8a77a','fire'=>'#ee8130','water'=>'#6390f0','electric'=>'#f7d02c','grass'=>'#7ac74c',
    'ice'=>'#96d9d6','fighting'=>'#c22e28','poison'=>'#a33ea1','ground'=>'#e2bf65','flying'=>'#a98ff3',
    'psychic'=>'#f95587','bug'=>'#a6b91a','rock'=>'#b6a136','ghost'=>'#735797','dragon'=>'#6f35fc',
    'dark'=>'#705746','steel'=>'#b7b7ce','fairy'=>'#d685ad',
];

$busca  = mb_strtolower(trim($_GET['busca'] ?? ''));
$pagina = max(1, (int)($_GET['pagina'] ?? 1));
$erro   = null;
$cards  = [];

// Lista completa (só nome + url). A PokéAPI não tem busca, então filtramos aqui.
$lista = getJson(API . '/pokemon?limit=2000', CACHE_LISTA);
if (!$lista) {
    $erro = 'Não foi possível acessar a PokéAPI agora. Tente novamente em instantes.';
    $total = 0;
} else {
    $todos = $lista['results'];
    if ($busca !== '') {
        $todos = array_values(array_filter($todos, fn($p) => str_contains($p['name'], $busca)));
    }
    $total = count($todos);
    $totalPaginas = max(1, (int)ceil($total / POR_PAGINA));
    $pagina = min($pagina, $totalPaginas);
    $fatia = array_slice($todos, ($pagina - 1) * POR_PAGINA, POR_PAGINA);

    $detalhes = getDetalhes(array_column($fatia, 'url'));
    foreach ($fatia as $p) {
        $d = $detalhes[$p['url']] ?? null;
        if (!$d) continue;
        $cards[] = [
            'id'    => $d['id'],
            'nome'  => $d['name'],
            'tipos' => array_map(fn($t) => $t['type']['name'], $d['types']),
            'altura'=> $d['height'] / 10,   // decímetros -> metros
            'peso'  => $d['weight'] / 10,   // hectogramas -> kg
            'img'   => $d['sprites']['other']['official-artwork']['front_default']
                       ?? $d['sprites']['front_default'] ?? '',
        ];
    }
}
$totalPaginas = $totalPaginas ?? 1;

function urlPagina(int $p, string $busca): string {
    return '?' . http_build_query(['busca' => $busca, 'pagina' => $p]);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pokédex</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; font-family: system-ui, sans-serif; background: #f2f2f2; color: #222; }
  header { background: #cc0000; color: #fff; padding: 20px; text-align: center; }
  header h1 { margin: 0 0 12px; }
  form { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; }
  input[type=text] { padding: 10px; width: 260px; max-width: 100%; border: 0; border-radius: 6px; }
  button { padding: 10px 18px; border: 0; border-radius: 6px; background: #222; color: #fff; cursor: pointer; }
  main { max-width: 1100px; margin: 24px auto; padding: 0 16px; }
  .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 16px; }
  .card { background: #fff; border-radius: 10px; box-shadow: 0 1px 4px rgba(0,0,0,.15); text-align: center; padding: 12px; }
  .card img { width: 140px; height: 140px; object-fit: contain; }
  .num { color: #888; font-size: .8rem; }
  .card h2 { font-size: 1.05rem; margin: 2px 0 8px; text-transform: capitalize; }
  .tipo { display: inline-block; color: #fff; font-size: .72rem; padding: 3px 10px; border-radius: 12px; margin: 0 2px; text-transform: capitalize; }
  .info { font-size: .78rem; color: #666; margin-top: 8px; }
  .erro { background: #fdd; padding: 14px; border-radius: 6px; }
  nav { display: flex; gap: 12px; justify-content: center; align-items: center; margin: 24px 0; }
  nav a { color: #fff; background: #cc0000; padding: 8px 16px; border-radius: 6px; text-decoration: none; }
  footer { text-align: center; color: #888; font-size: .8rem; padding: 20px; }
</style>
</head>
<body>
<header>
  <h1>Pokédex</h1>
  <form method="get">
    <input type="text" name="busca" value="<?= h($busca) ?>" placeholder="Nome contém... (ex: char)">
    <button type="submit">Buscar</button>
  </form>
</header>

<main>
<?php if ($erro): ?>
  <div class="erro"><strong>Erro:</strong> <?= h($erro) ?></div>
<?php elseif (!$cards): ?>
  <p>Nenhum Pokémon encontrado.</p>
<?php else: ?>
  <p><?= $total ?> Pokémon encontrado(s).</p>
  <div class="grid">
  <?php foreach ($cards as $c): ?>
    <div class="card">
      <?php if ($c['img']): ?><img src="<?= h($c['img']) ?>" alt="<?= h($c['nome']) ?>" loading="lazy"><?php endif; ?>
      <div class="num">#<?= str_pad((string)$c['id'], 4, '0', STR_PAD_LEFT) ?></div>
      <h2><?= h($c['nome']) ?></h2>
      <?php foreach ($c['tipos'] as $t): ?>
        <span class="tipo" style="background: <?= h($cores[$t] ?? '#777') ?>"><?= h($t) ?></span>
      <?php endforeach; ?>
      <div class="info"><?= number_format($c['altura'], 1, ',', '') ?> m &middot; <?= number_format($c['peso'], 1, ',', '') ?> kg</div>
    </div>
  <?php endforeach; ?>
  </div>

  <nav>
    <?php if ($pagina > 1): ?><a href="<?= h(urlPagina($pagina - 1, $busca)) ?>">&laquo; Anterior</a><?php endif; ?>
    <span>Página <?= $pagina ?> de <?= $totalPaginas ?></span>
    <?php if ($pagina < $totalPaginas): ?><a href="<?= h(urlPagina($pagina + 1, $busca)) ?>">Próxima &raquo;</a><?php endif; ?>
  </nav>
<?php endif; ?>
</main>

<footer>Dados de <a href="https://pokeapi.co" target="_blank" rel="noopener">PokéAPI</a></footer>
</body>
</html>