<?php
// =====================
// DASHBOARD (TXT + Chart.js)
// =====================
$archivoActivos = "datos/activos.txt";
$archivoRiesgos = "datos/riesgos.txt";
$archivoTrat = "datos/tratamientos.txt";
$archivoRiesgosHist = "datos/riesgos_historial.txt";

function leerLineas($archivo){
  if (!file_exists($archivo)) return [];
  return file($archivo, FILE_IGNORE_NEW_LINES);
}

function norm($s){
  return strtolower(trim((string)$s));
}

function parseActivo($linea){
  $d = explode("|", $linea);
  if (count($d) < 8) return null;

  // Soportamos varios formatos (lo importante para dashboard):
  // ID, Nombre, Criticidad, PII, Estado
  $id = $d[0] ?? "";
  $nombre = $d[1] ?? "";

  // intentamos ubicar criticidad y pii por posiciones típicas
  // formato esperado actual: ...|dependencias|criticidad|pii|estado|fecha
  $criticidad = "";
  $pii = "";
  $estado = "";

  if (count($d) >= 12) {
    // suele ser: [9]=criticidad, [10]=pii, [11]=estado
    $criticidad = $d[9] ?? "";
    $pii = $d[10] ?? "";
    $estado = $d[11] ?? "";
  } else {
    // fallback: busca palabras típicas
    foreach($d as $x){
      $nx = norm($x);
      if (in_array($nx, ["baja","media","alta","critica","crítica"])) $criticidad = $x;
      if (in_array($nx, ["si","sí","no"])) $pii = $x; // OJO: esto puede confundir si hay otros "si/no", pero sirve para fallback
      if (in_array($nx, ["activo","inactivo"])) $estado = $x;
    }
  }

  return [
    "id"=>$id,
    "nombre"=>$nombre,
    "criticidad"=>$criticidad,
    "pii"=>$pii,
    "estado"=>$estado
  ];
}

function parseRiesgo($linea){
  $d = explode("|", $linea);
  // RID|Riesgo|Escenario|Activo|Criticidad|PII|P|ImpCIA|ImpDer|IFinal|R|Nivel|Fecha
  if (count($d) < 13) return null;
  if (!preg_match('/^R-\d+$/', trim($d[0]))) return null;

  return [
    "rid" => $d[0],
    "nivel" => $d[11],
    "r" => (int)$d[10],
  ];
}

function parseTrat($linea){
  $d = explode("|", $linea);
  // Nuevo:
  // TID|RID|Riesgo|Activo|Estrategia|Controles|Responsable|FechaObjetivo|Estado|Evidencia|FechaRegistro
  if (count($d) >= 11 && preg_match('/^T-\d+$/', trim($d[0]))) {
    return [
      "tid"=>$d[0],
      "rid"=>$d[1] ?? "",
      "estado"=>$d[8] ?? ""
    ];
  }
  // Legacy:
  // TID|riesgo_ref|estrategia|controles|responsable|fecha_objetivo|estado|evidencia|fecha_registro
  if (count($d) >= 9 && preg_match('/^T-\d+$/', trim($d[0]))) {
    $rid = "";
    if (preg_match('/R-\d+/', $d[1], $m)) $rid = $m[0];
    return [
      "tid"=>$d[0],
      "rid"=>$rid,
      "estado"=>$d[6] ?? ""
    ];
  }
  return null;
}

function extraerNeutralizado($linea){
  // Busca "Neutralizado:YYYY-MM-DD"
  if (strpos($linea, "Neutralizado:") === false) return "";
  $parts = explode("|", $linea);
  foreach($parts as $p){
    $p = trim($p);
    if (str_starts_with($p, "Neutralizado:")) {
      return trim(str_replace("Neutralizado:", "", $p));
    }
  }
  return "";
}

// =====================
// Lectura de datos
// =====================
$actRaw = leerLineas($archivoActivos);
$riesRaw = leerLineas($archivoRiesgos);
$tratRaw = leerLineas($archivoTrat);
$histRaw = leerLineas($archivoRiesgosHist);

$activos = [];
foreach($actRaw as $l){
  if (trim($l)==="") continue;
  $a = parseActivo($l);
  if ($a) $activos[] = $a;
}

$riesgos = [];
foreach($riesRaw as $l){
  if (trim($l)==="") continue;
  $r = parseRiesgo($l);
  if ($r) $riesgos[] = $r;
}

$tratamientos = [];
$tratByRid = [];
foreach($tratRaw as $l){
  if (trim($l)==="") continue;
  $t = parseTrat($l);
  if ($t) {
    $tratamientos[] = $t;
    if (preg_match('/^R-\d+$/', trim($t["rid"]))) $tratByRid[trim($t["rid"])] = true;
  }
}

// =====================
// KPIs
// =====================
$totalActivos = count($activos);
$totalRiesgos = count($riesgos);
$totalTrat = count($tratamientos);

// Riesgos pendientes = riesgos sin tratamiento
$pendientes = 0;
foreach($riesgos as $r){
  if (!isset($tratByRid[$r["rid"]])) $pendientes++;
}
$riesgosConTrat = $totalRiesgos - $pendientes;

// Tratamientos por estado (tu flujo: Pendiente / En progreso / Implementado; Finalizado ya se mueve a historial)
$tratPorEstado = ["Pendiente"=>0, "En progreso"=>0, "Implementado"=>0, "Finalizado"=>0];
foreach($tratamientos as $t){
  $st = $t["estado"];
  if (norm($st)==="revisado") $st = "Finalizado"; // compat
  if (!isset($tratPorEstado[$st])) $tratPorEstado[$st] = 0;
  $tratPorEstado[$st]++;
}

// Riesgos por nivel
$riesgosPorNivel = ["Bajo"=>0, "Medio"=>0, "Alto"=>0, "Crítico"=>0];
foreach($riesgos as $r){
  $nv = trim($r["nivel"]);
  if (norm($nv)==="critico") $nv = "Crítico";
  if (!isset($riesgosPorNivel[$nv])) $riesgosPorNivel[$nv] = 0;
  $riesgosPorNivel[$nv]++;
}

// Activos por criticidad
$actPorCrit = ["Baja"=>0, "Media"=>0, "Alta"=>0, "Crítica"=>0];
foreach($activos as $a){
  $c = trim($a["criticidad"]);
  if ($c==="") continue;
  if (norm($c)==="critica") $c = "Crítica";
  if (!isset($actPorCrit[$c])) $actPorCrit[$c] = 0;
  $actPorCrit[$c]++;
}

// Activos PII Si/No
$actPII = ["Sí"=>0, "No"=>0];
foreach($activos as $a){
  $p = trim($a["pii"]);
  if (norm($p)==="si") $p = "Sí";
  if ($p==="") continue;
  if (!isset($actPII[$p])) $actPII[$p] = 0;
  $actPII[$p]++;
}

// Neutralizados este mes (desde historial riesgos)
$mesActual = date("Y-m");
$neutralizadosMes = 0;
foreach($histRaw as $l){
  if (trim($l)==="") continue;
  $f = extraerNeutralizado($l);
  if ($f !== "" && str_starts_with($f, $mesActual)) $neutralizadosMes++;
}

// Para un donut simple: neutralizados este mes vs el resto del historial
$totalNeutralizadosHist = 0;
foreach($histRaw as $l){
  if (trim($l)==="") continue;
  if (extraerNeutralizado($l) !== "") $totalNeutralizadosHist++;
}
$neutralizadosOtros = max(0, $totalNeutralizadosHist - $neutralizadosMes);

// =====================
// Datos para JS
// =====================
$js = [
  "kpis" => [
    "activos"=>$totalActivos,
    "riesgos"=>$totalRiesgos,
    "trat"=>$totalTrat,
    "pendientes"=>$pendientes,
    "conTrat"=>$riesgosConTrat,
    "neutralizadosMes"=>$neutralizadosMes
  ],
  "tratPorEstado" => $tratPorEstado,
  "riesgosPorNivel" => $riesgosPorNivel,
  "actPorCrit" => $actPorCrit,
  "actPII" => $actPII,
  "neutralizados" => [
    "Este mes"=>$neutralizadosMes,
    "Otros"=>$neutralizadosOtros
  ]
];
?>
<?php include 'includes/nav.php'; ?>

<div class="container">
  <div class="card">

    <div class="page-header">
      <div>
        <h2 class="page-title">📊 Dashboard</h2>
        <p class="subtitle justify">Resumen ejecutivo del estado de activos, riesgos y tratamientos (con gráficos tipo pastel).</p>
      </div>
    </div>

    <!-- KPIs -->
    <div class="kpi-grid">
      <div class="kpi">
        <div class="kpi-title">Activos totales</div>
        <div class="kpi-value"><?php echo (int)$totalActivos; ?></div>
      </div>
      <div class="kpi">
        <div class="kpi-title">Riesgos activos</div>
        <div class="kpi-value"><?php echo (int)$totalRiesgos; ?></div>
      </div>
      <div class="kpi">
        <div class="kpi-title">Tratamientos activos</div>
        <div class="kpi-value"><?php echo (int)$totalTrat; ?></div>
      </div>
      <div class="kpi">
        <div class="kpi-title">Riesgos pendientes</div>
        <div class="kpi-value"><?php echo (int)$pendientes; ?></div>
      </div>
      <div class="kpi">
        <div class="kpi-title">Riesgos con tratamiento</div>
        <div class="kpi-value"><?php echo (int)$riesgosConTrat; ?></div>
      </div>
      <div class="kpi">
        <div class="kpi-title">Neutralizados este mes</div>
        <div class="kpi-value"><?php echo (int)$neutralizadosMes; ?></div>
      </div>
    </div>

    <hr class="hr-soft">

    <!-- Gráficas -->
    <div class="charts-grid">
      <div class="chart-card">
        <h3>🥧 Tratamientos por estado</h3>
        <canvas id="chartTratEstado" height="220"></canvas>
      </div>

      <div class="chart-card">
        <h3>🥧 Riesgos por nivel</h3>
        <canvas id="chartRiesgoNivel" height="220"></canvas>
      </div>

      <div class="chart-card">
        <h3>🥧 Activos por criticidad</h3>
        <canvas id="chartActCrit" height="220"></canvas>
      </div>

      <div class="chart-card">
        <h3>🥧 Activos con PII</h3>
        <canvas id="chartActPII" height="220"></canvas>
      </div>

      <div class="chart-card">
        <h3>🍩 Neutralizados</h3>
        <p class="subtitle">Este mes vs histórico</p>
        <canvas id="chartNeutralizados" height="220"></canvas>
      </div>

      <div class="chart-card">
        <h3>🍩 Pendientes vs con tratamiento</h3>
        <canvas id="chartPendientes" height="220"></canvas>
      </div>
    </div>

    <p class="footer-note justify">
      Tip: si quieres que “Mitigados en el mes” sea estrictamente “estrategia = Mitigar”, podemos calcularlo desde el historial de tratamientos también.
    </p>
  </div>
</div>

<!-- Chart.js (CDN) -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
const DATA = <?php echo json_encode($js, JSON_UNESCAPED_UNICODE); ?>;

function makePie(id, labels, values) {
  const ctx = document.getElementById(id);
  if (!ctx) return;
  new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels,
      datasets: [{
        data: values,
        borderWidth: 1,
      }]
    },
    options: {
      responsive: true,
      plugins: {
        legend: { position: 'bottom' }
      },
      cutout: '55%'
    }
  });
}

// Tratamientos por estado
makePie(
  "chartTratEstado",
  Object.keys(DATA.tratPorEstado),
  Object.values(DATA.tratPorEstado)
);

// Riesgos por nivel
makePie(
  "chartRiesgoNivel",
  Object.keys(DATA.riesgosPorNivel),
  Object.values(DATA.riesgosPorNivel)
);

// Activos por criticidad
makePie(
  "chartActCrit",
  Object.keys(DATA.actPorCrit),
  Object.values(DATA.actPorCrit)
);

// Activos PII
makePie(
  "chartActPII",
  Object.keys(DATA.actPII),
  Object.values(DATA.actPII)
);

// Neutralizados (mes vs otros)
makePie(
  "chartNeutralizados",
  Object.keys(DATA.neutralizados),
  Object.values(DATA.neutralizados)
);

// Pendientes vs con tratamiento
makePie(
  "chartPendientes",
  ["Pendientes", "Con tratamiento"],
  [DATA.kpis.pendientes, DATA.kpis.conTrat]
);
</script>


