<?php
$archivoActivos = "datos/activos.txt";
$archivoRiesgos = "datos/riesgos.txt";
$archivoTrat = "datos/tratamientos.txt";
$archivoRiesgosHist = "datos/riesgos_historial.txt";

function leerLineas($archivo){
  if (!file_exists($archivo)) return [];
  return file($archivo, FILE_IGNORE_NEW_LINES);
}
function norm($s){ return strtolower(trim((string)$s)); }

function leerActivosMap($archivo){
  $map = [];
  if (!file_exists($archivo)) return $map;
  $lineas = file($archivo, FILE_IGNORE_NEW_LINES);
  foreach($lineas as $l){
    if (trim($l)==="") continue;
    $d = explode("|",$l);

    // compat viejo 12 -> agrega estado
    if (count($d) === 12) { $d[] = $d[11]; $d[11] = "Activo"; }
    if (count($d) < 13) continue;

    $nombre = $d[1];
    $criticidad = $d[9];
    $pii = $d[10];
    $estado = $d[11];
    $map[$nombre] = ["estado"=>$estado,"criticidad"=>$criticidad,"pii"=>$pii];
  }
  return $map;
}

function leerRiesgos($archivo){
  $riesgos = [];
  if (!file_exists($archivo)) return $riesgos;
  $lineas = file($archivo, FILE_IGNORE_NEW_LINES);
  foreach($lineas as $l){
    if (trim($l)==="") continue;
    $d = explode("|",$l);
    if (count($d) >= 13 && preg_match('/^R-\d+$/',$d[0])) {
      $riesgos[] = [
        "rid"=>$d[0],
        "riesgo"=>$d[1],
        "escenario"=>$d[2],
        "activo"=>$d[3],
        "pii"=>$d[5],
        "r"=>(int)$d[10],
        "nivel"=>$d[11],
        "fecha"=>$d[12],
      ];
    }
  }
  return $riesgos;
}

function parseTrat($linea){
  $d = explode("|",$linea);
  // new: TID|RID|...|Estado|...|FechaRegistro
  if (count($d) >= 11 && preg_match('/^T-\d+$/',trim($d[0]))) {
    return ["tid"=>$d[0],"rid"=>$d[1] ?? "","estado"=>$d[8] ?? "","fecha_obj"=>$d[7] ?? ""];
  }
  // legacy
  if (count($d) >= 9 && preg_match('/^T-\d+$/',trim($d[0]))) {
    $rid=""; if (preg_match('/R-\d+/',$d[1],$m)) $rid=$m[0];
    return ["tid"=>$d[0],"rid"=>$rid,"estado"=>$d[6] ?? "","fecha_obj"=>$d[5] ?? ""];
  }
  return null;
}

function extraerNeutralizado($linea){
  if (strpos($linea,"Neutralizado:")===false) return "";
  $parts = explode("|",$linea);
  foreach($parts as $p){
    $p=trim($p);
    if (str_starts_with($p,"Neutralizado:")) return trim(str_replace("Neutralizado:","",$p));
  }
  return "";
}

// ===== Cargar datos =====
$activosMap = leerActivosMap($archivoActivos);
$riesgos = leerRiesgos($archivoRiesgos);

$tratRaw = leerLineas($archivoTrat);
$tratamientos = [];
$tratByRid = [];
$tratEstado = ["Pendiente"=>0,"En progreso"=>0,"Implementado"=>0,"Finalizado"=>0];

foreach($tratRaw as $l){
  if (trim($l)==="") continue;
  $t = parseTrat($l);
  if (!$t) continue;

  $st = $t["estado"];
  if (norm($st)==="revisado") $st="Finalizado";
  $t["estado"] = $st;

  $tratamientos[] = $t;
  if ($t["rid"]!=="") $tratByRid[$t["rid"]] = true;
  if (!isset($tratEstado[$st])) $tratEstado[$st]=0;
  $tratEstado[$st]++;
}

$totalActivos = count($activosMap);
$totalRiesgos = count($riesgos);
$totalTrat = count($tratamientos);

$pendientes = 0;
$criticosSinTrat = 0;
$inactivosConRiesgo = 0;

foreach($riesgos as $r){
  $sinTrat = !isset($tratByRid[$r["rid"]]);
  if ($sinTrat) $pendientes++;

  $nivel = norm($r["nivel"]);
  $esCritico = ($nivel==="crítico" || $nivel==="critico");
  if ($sinTrat && $esCritico) $criticosSinTrat++;

  $actEstado = isset($activosMap[$r["activo"]]) ? norm($activosMap[$r["activo"]]["estado"]) : "";
  if ($actEstado==="inactivo") $inactivosConRiesgo++;
}

$hoy = date("Y-m-d");
$vencidos = 0;
foreach($tratamientos as $t){
  $f = trim($t["fecha_obj"]);
  if ($f!=="" && $f < $hoy && norm($t["estado"])!=="finalizado") $vencidos++;
}

// Neutralizados este mes desde historial
$mesActual = date("Y-m");
$histRaw = leerLineas($archivoRiesgosHist);
$neutralizadosMes = 0;
foreach($histRaw as $l){
  if (trim($l)==="") continue;
  $f = extraerNeutralizado($l);
  if ($f!=="" && str_starts_with($f,$mesActual)) $neutralizadosMes++;
}

// Top riesgos por R
usort($riesgos, fn($a,$b)=> $b["r"] <=> $a["r"]);
$top = array_slice($riesgos, 0, 3);

// Datos mini gráfico: pendientes vs con tratamiento
$conTrat = max(0, $totalRiesgos - $pendientes);

include 'includes/nav.php';
?>

<div class="container">
  <div class="card home-hero">
    <div class="home-hero-inner">
      <div>
        <h1 class="home-title">🧠 RIESG-O-MATIC</h1>
        <p class="home-tagline">“No elimina riesgos… pero sí excusas.” 😄</p>
        <p class="home-desc justify">
          Centro de mando para inventario, evaluación y tratamiento. Aquí no vienes a “ver menús”:
          vienes a ver <b>qué está ardiendo</b> y qué debes tocar primero.
        </p>
        <div class="quick-actions">
          <a href="activos.php?new=1" class="btn btn-primary">➕ Nuevo activo</a>
          <a href="riesgos.php?new=1" class="btn btn-primary">➕ Nuevo riesgo</a>
          <a href="tratamiento.php?new=1" class="btn btn-primary">➕ Nuevo tratamiento</a>
          <a href="dashboard.php" class="btn">📊 Ver Dashboard</a>
        </div>
      </div>

      <div class="home-mini">
        <div class="home-kpis">
          <div class="kpi"><div class="kpi-title">Activos</div><div class="kpi-value"><?php echo $totalActivos; ?></div></div>
          <div class="kpi"><div class="kpi-title">Riesgos</div><div class="kpi-value"><?php echo $totalRiesgos; ?></div></div>
          <div class="kpi"><div class="kpi-title">Pendientes</div><div class="kpi-value"><?php echo $pendientes; ?></div></div>
          <div class="kpi"><div class="kpi-title">En progreso</div><div class="kpi-value"><?php echo $tratEstado["En progreso"] ?? 0; ?></div></div>
          <div class="kpi"><div class="kpi-title">Neutralizados (mes)</div><div class="kpi-value"><?php echo $neutralizadosMes; ?></div></div>
          <div class="kpi"><div class="kpi-title">Vencidos</div><div class="kpi-value"><?php echo $vencidos; ?></div></div>
        </div>

        <div class="home-chart">
          <div class="home-chart-title">🥧 Pendientes vs Tratados</div>
          <canvas id="miniPie" height="180"></canvas>
        </div>
      </div>
    </div>
  </div>

  <div class="home-grid">

    <div class="card home-panel">
      <h3>🚨 Alertas inteligentes</h3>
      <ul class="home-list">
        <li>
          <span class="pill <?php echo ($criticosSinTrat>0 ? "pill-bad" : "pill-good"); ?>">
            <?php echo $criticosSinTrat; ?>
          </span>
          Riesgos <b>críticos</b> sin tratamiento.
        </li>
        <li>
          <span class="pill <?php echo ($vencidos>0 ? "pill-warn" : "pill-good"); ?>">
            <?php echo $vencidos; ?>
          </span>
          Tratamientos con <b>fecha objetivo vencida</b>.
        </li>
        <li>
          <span class="pill <?php echo ($inactivosConRiesgo>0 ? "pill-warn" : "pill-good"); ?>">
            <?php echo $inactivosConRiesgo; ?>
          </span>
          Riesgos asociados a activos <b>inactivos</b>.
        </li>
      </ul>
      <p class="subtitle justify">
        Tip rápido: si tienes críticos sin tratamiento, el “Centro de mando” te juzga en silencio. 😅
      </p>
    </div>

    <div class="card home-panel">
      <h3>🔥 Top 3 riesgos (por R)</h3>
      <?php if (count($top)===0): ?>
        <div class="alert">Aún no hay riesgos. Crea uno para que esto se ponga interesante.</div>
      <?php else: ?>
        <ol class="home-top">
          <?php foreach($top as $r): ?>
            <li>
              <div class="home-top-main">
                <div class="home-top-title">
                  <b><?php echo htmlspecialchars($r["rid"]); ?></b> — <?php echo htmlspecialchars($r["riesgo"]); ?>
                  <span class="badge"><?php echo htmlspecialchars($r["nivel"]); ?></span>
                </div>
                <div class="home-top-sub">
                  Activo: <b><?php echo htmlspecialchars($r["activo"]); ?></b> · R=<b><?php echo (int)$r["r"]; ?></b> · PII: <?php echo htmlspecialchars($r["pii"]); ?>
                </div>
              </div>
              <div class="home-top-actions">
                <a class="btn btn-smaller" href="tratamiento.php?new=1&rid=<?php echo urlencode($r["rid"]); ?>">🧩 Configurar</a>
                <a class="btn btn-smaller" href="riesgos.php">Ver</a>
              </div>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </div>

    <div class="card home-panel">
      <h3>🧭 ¿Qué hago ahora?</h3>
      <div class="home-steps">
        <div class="step">
          <div class="step-n">1</div>
          <div class="step-t"><b>Identifica</b> activos críticos y si tratan PII.</div>
        </div>
        <div class="step">
          <div class="step-n">2</div>
          <div class="step-t"><b>Evalúa</b> riesgos (R = P×I) y prioriza.</div>
        </div>
        <div class="step">
          <div class="step-n">3</div>
          <div class="step-t"><b>Trata</b> (mitigar/transferir/aceptar/evitar) y sigue estados.</div>
        </div>
      </div>
      <p class="subtitle justify">
        Consejo: si dudas, empieza por los riesgos <b>Críticos</b> con <b>PII</b>. Ahí duele más.
      </p>
    </div>

  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
new Chart(document.getElementById('miniPie'), {
  type: 'doughnut',
  data: {
    labels: ['Pendientes', 'Con tratamiento'],
    datasets: [{
      data: [<?php echo (int)$pendientes; ?>, <?php echo (int)$conTrat; ?>],
      borderWidth: 1
    }]
  },
  options: {
    responsive: true,
    plugins: { legend: { position: 'bottom' } },
    cutout: '60%'
  }
});
</script>
