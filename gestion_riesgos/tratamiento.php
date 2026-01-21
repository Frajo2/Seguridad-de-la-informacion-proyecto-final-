<?php
$archivoActivos = "datos/activos.txt";
$archivoRiesgos = "datos/riesgos.txt";
$archivoTrat = "datos/tratamientos.txt";

$archivoRiesgosHist = "datos/riesgos_historial.txt";
$archivoTratHist = "datos/tratamientos_historial.txt";

$modoNuevo = isset($_GET["new"]) && $_GET["new"] == "1";
$mensaje = "";

// Preselección de riesgo desde pendientes
$prefillRid = isset($_GET["rid"]) ? trim($_GET["rid"]) : "";

// Edición / eliminación de tratamiento
$modoEditarTrat = isset($_GET["edit"]) && $_GET["edit"] !== "";
$modoEliminarTrat = isset($_GET["delete"]) && $_GET["delete"] !== "";
$tidEdit = $modoEditarTrat ? trim($_GET["edit"]) : "";
$tidDelete = $modoEliminarTrat ? trim($_GET["delete"]) : "";

function limpiar($texto) {
    $texto = trim($texto);
    $texto = str_replace(["|", "\r", "\n"], ["-", " ", " "], $texto);
    return $texto;
}

function generarTID($lineas) {
    $max = 0;
    foreach ($lineas as $l) {
        $p = explode("|", trim($l));
        if (count($p) >= 1 && preg_match('/T-(\d+)/', $p[0], $m)) {
            $n = (int)$m[1];
            if ($n > $max) $max = $n;
        }
    }
    $nuevo = $max + 1;
    return "T-" . str_pad((string)$nuevo, 3, "0", STR_PAD_LEFT);
}

function badgeEstado($e){
    // ✅ Compatibilidad: si hay datos viejos que dicen "Revisado", trátalos como "Finalizado"
    if (strtolower(trim($e)) === "revisado") $e = "Finalizado";

    $e2 = strtolower(trim($e));
    if ($e2 === "finalizado") return "badge badge-good";
    if ($e2 === "implementado") return "badge";
    if ($e2 === "en progreso") return "badge badge-warn";
    if ($e2 === "pendiente") return "badge badge-bad";
    return "badge";
}



function badgeNivel($n){
    $n2 = strtolower(trim($n));
    if ($n2 === "crítico" || $n2 === "critico") return "badge badge-bad";
    if ($n2 === "alto") return "badge badge-warn";
    if ($n2 === "medio") return "badge";
    return "badge badge-good";
}

function badgeEstadoActivo($e){
    $e2 = strtolower(trim($e));
    if ($e2 === "activo") return "badge badge-good";
    return "badge badge-bad";
}

function leerActivosMap($archivoActivos){
    $map = []; // nombre => [estado, criticidad, pii]
    if (!file_exists($archivoActivos)) return $map;

    $lineas = file($archivoActivos, FILE_IGNORE_NEW_LINES);
    foreach($lineas as $l){
        if (trim($l)==="") continue;
        $d = explode("|", $l);

        // compat viejo (12 campos sin estado)
        if (count($d) === 12) {
            $d[] = $d[11];      // fecha al final
            $d[11] = "Activo";  // estado
        }
        if (count($d) < 13) continue;

        $nombre = $d[1];
        $criticidad = $d[9];
        $pii = $d[10];
        $estado = $d[11];

        $map[$nombre] = [
            "estado" => $estado,
            "criticidad" => $criticidad,
            "pii" => $pii
        ];
    }
    return $map;
}

function leerRiesgos($archivoRiesgos){
    $riesgos = []; // rid => data
    if (!file_exists($archivoRiesgos)) return $riesgos;

    $lineas = file($archivoRiesgos, FILE_IGNORE_NEW_LINES);
    foreach($lineas as $l){
        if (trim($l)==="") continue;
        $d = explode("|", $l);

        // RID|Riesgo|Escenario|Activo|Criticidad|PII|P|ImpCIA|ImpDer|IFinal|R|Nivel|Fecha
        if (count($d) >= 13 && preg_match('/^R-\d+$/', $d[0])) {
            $rid = $d[0];
            $riesgos[$rid] = [
                "rid" => $rid,
                "riesgo" => $d[1],
                "escenario" => $d[2],
                "activo" => $d[3],
                "criticidad" => $d[4],
                "pii" => $d[5],
                "p" => $d[6],
                "i" => $d[9],
                "r" => $d[10],
                "nivel" => $d[11],
                "fecha" => $d[12],
                "raw" => $l
            ];
        }
    }
    return $riesgos;
}

function leerLineas($archivo){
    if (!file_exists($archivo)) return [];
    return file($archivo, FILE_IGNORE_NEW_LINES);
}

function guardarLineas($archivo, $lineas){
    $out = [];
    foreach($lineas as $l){
        if (trim($l)==="") continue;
        $out[] = $l;
    }
    file_put_contents($archivo, implode(PHP_EOL, $out) . (count($out) ? PHP_EOL : ""));
}

function appendLinea($archivo, $linea){
    file_put_contents($archivo, $linea . PHP_EOL, FILE_APPEND);
}

/* ---- Tratamientos: parse ---- */
function parseTratamientoLinea($linea){
    $d = explode("|", $linea);

    // NUEVO:
    // TID|RID|Riesgo|Activo|Estrategia|Controles|Responsable|FechaObjetivo|Estado|Evidencia|FechaRegistro
    if (count($d) >= 11 && preg_match('/^T-\d+$/', $d[0])) {
        return [
            "format" => "new",
            "tid" => $d[0],
            "rid" => $d[1],
            "riesgo" => $d[2],
            "activo" => $d[3],
            "estrategia" => $d[4],
            "controles" => $d[5],
            "responsable" => $d[6],
            "fecha_objetivo" => $d[7],
            "estado" => $d[8],
            "evidencia" => $d[9],
            "fecha_registro" => $d[10],
            "raw" => $d,
            "raw_line" => $linea
        ];
    }

    // LEGACY:
    // TID|riesgo_ref|estrategia|controles|responsable|fecha_objetivo|estado|evidencia|fecha_registro
    if (count($d) >= 9 && preg_match('/^T-\d+$/', $d[0])) {
        $ridExtraido = "";
        if (preg_match('/R-\d+/', $d[1], $m)) $ridExtraido = $m[0];

        return [
            "format" => "legacy",
            "tid" => $d[0],
            "rid" => $ridExtraido,
            "riesgo" => $d[1],
            "activo" => "",
            "estrategia" => $d[2],
            "controles" => $d[3],
            "responsable" => $d[4],
            "fecha_objetivo" => $d[5],
            "estado" => $d[6],
            "evidencia" => $d[7],
            "fecha_registro" => $d[8],
            "raw" => $d,
            "raw_line" => $linea
        ];
    }

    return null;
}

function buildTratamientos($rawLines){
    $lista = [];
    $byRid = []; // rid => true
    foreach($rawLines as $l){
        if (trim($l)==="") continue;
        $t = parseTratamientoLinea($l);
        if (!$t) continue;

        $lista[] = $t;
        if ($t["rid"] !== "" && preg_match('/^R-\d+$/', $t["rid"])) $byRid[$t["rid"]] = true;
    }
    return [$lista, $byRid];
}

/* ---- ARCHIVO: mover a historial ---- */
function archivarNeutralizado($tid, $rid, $archivoTrat, $archivoRiesgos, $archivoTratHist, $archivoRiesgosHist) {
    $fechaCierre = date("Y-m-d");

    // 1) Mover tratamiento a historial (y borrarlo del actual)
    $tratRaw = leerLineas($archivoTrat);
    $nuevasTrat = [];
    $lineaTratMover = "";
    foreach($tratRaw as $l){
        $t = parseTratamientoLinea($l);
        if ($t && $t["tid"] === $tid) {
            // Agregamos FechaCierre al final para historial (no rompe nada)
            $lineaTratMover = $l . "|Cierre:" . $fechaCierre;
            continue;
        }
        $nuevasTrat[] = $l;
    }

    if ($lineaTratMover !== "") {
        guardarLineas($archivoTrat, $nuevasTrat);
        appendLinea($archivoTratHist, $lineaTratMover);
    }

    // 2) Mover riesgo a historial (y borrarlo del actual)
    if (preg_match('/^R-\d+$/', $rid)) {
        $riesRaw = leerLineas($archivoRiesgos);
        $nuevasRies = [];
        $lineaRiesMover = "";

        foreach($riesRaw as $l){
            if (preg_match('/^' . preg_quote($rid, '/') . '\|/', $l)) {
                $lineaRiesMover = $l . "|Neutralizado:" . $fechaCierre . "|Por:" . $tid;
                continue;
            }
            $nuevasRies[] = $l;
        }

        if ($lineaRiesMover !== "") {
            guardarLineas($archivoRiesgos, $nuevasRies);
            appendLinea($archivoRiesgosHist, $lineaRiesMover);
        }
    }

    return $fechaCierre;
}

/* ===== Setup ===== */
if (!is_dir("datos")) mkdir("datos");
foreach ([$archivoActivos, $archivoRiesgos, $archivoTrat, $archivoRiesgosHist, $archivoTratHist] as $f) {
    if (!file_exists($f)) file_put_contents($f, "");
}

$activosMap = leerActivosMap($archivoActivos);
$riesgosMap = leerRiesgos($archivoRiesgos);

$tratRaw = leerLineas($archivoTrat);
list($tratLista, $tratByRid) = buildTratamientos($tratRaw);

/* ===== Eliminar tratamiento (manual) ===== */
if ($modoEliminarTrat) {
    $tid = limpiar($tidDelete);

    $nuevas = [];
    $encontro = false;
    foreach($tratRaw as $l){
        $t = parseTratamientoLinea($l);
        if ($t && $t["tid"] === $tid) {
            $encontro = true;
            continue;
        }
        $nuevas[] = $l;
    }

    if ($encontro) {
        guardarLineas($archivoTrat, $nuevas);
        $mensaje = "✅ Tratamiento eliminado: $tid";
        $tratRaw = leerLineas($archivoTrat);
        list($tratLista, $tratByRid) = buildTratamientos($tratRaw);
        $modoEditarTrat = false;
    } else {
        $mensaje = "⚠️ No se encontró el tratamiento a eliminar.";
    }
}

/* ===== Guardar edición de tratamiento ===== */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["modo_trat"]) && $_POST["modo_trat"] === "edit") {

    $tid = limpiar($_POST["tid"] ?? "");
    $estrategia = limpiar($_POST["estrategia"] ?? "");
    $controles = limpiar($_POST["controles"] ?? "");
    $responsable = limpiar($_POST["responsable"] ?? "");
    $fechaObjetivo = limpiar($_POST["fecha_objetivo"] ?? "");
    $estado = limpiar($_POST["estado"] ?? "");
    if (strtolower($estado) === "revisado") $estado = "Finalizado";
    $evidencia = limpiar($_POST["evidencia"] ?? "");

    if ($tid === "" || $estrategia === "" || $estado === "") {
        $mensaje = "⚠️ Completa al menos: Estrategia y Estado.";
        $modoEditarTrat = true;
        $tidEdit = $tid;
    } else {
        $nuevas = [];
        $encontro = false;

        $ridAsociado = "";

        foreach($tratRaw as $l){
            $t = parseTratamientoLinea($l);
            if ($t && $t["tid"] === $tid) {
                $encontro = true;
                $ridAsociado = $t["rid"];

                if ($t["format"] === "new") {
                    $raw = $t["raw"];
                    $raw[4] = $estrategia;
                    $raw[5] = $controles;
                    $raw[6] = $responsable;
                    $raw[7] = $fechaObjetivo;
                    $raw[8] = $estado;
                    $raw[9] = $evidencia;
                    $nuevas[] = implode("|", $raw);
                } else {
                    $raw = $t["raw"];
                    $raw[2] = $estrategia;
                    $raw[3] = $controles;
                    $raw[4] = $responsable;
                    $raw[5] = $fechaObjetivo;
                    $raw[6] = $estado;
                    $raw[7] = $evidencia;
                    $nuevas[] = implode("|", $raw);
                }

            } else {
                $nuevas[] = $l;
            }
        }

        if ($encontro) {
            guardarLineas($archivoTrat, $nuevas);

            // ✅ Si pasa a Implementado => archivar y sacar de Riesgos/Tratamientos
            if (strtolower($estado) === "finalizado") {
                $cierre = archivarNeutralizado($tid, $ridAsociado, $archivoTrat, $archivoRiesgos, $archivoTratHist, $archivoRiesgosHist);
                $mensaje = "✅ Tratamiento finalizado. Movido a historial (cierre: $cierre).";
            } else {
                $mensaje = "✅ Tratamiento actualizado: $tid";
            }

            $modoEditarTrat = false;

            // recargar
            $riesgosMap = leerRiesgos($archivoRiesgos);
            $tratRaw = leerLineas($archivoTrat);
            list($tratLista, $tratByRid) = buildTratamientos($tratRaw);

        } else {
            $mensaje = "⚠️ No se encontró el tratamiento a editar.";
            $modoEditarTrat = false;
        }
    }
}

/* ===== Guardar NUEVO tratamiento ===== */
if ($_SERVER["REQUEST_METHOD"] === "POST" && (!isset($_POST["modo_trat"]) || $_POST["modo_trat"] !== "edit")) {

    if (isset($_POST["rid"])) {
        $rid = limpiar($_POST["rid"] ?? "");
        $estrategia = limpiar($_POST["estrategia"] ?? "");
        $controles = limpiar($_POST["controles"] ?? "");
        $responsable = limpiar($_POST["responsable"] ?? "");
        $fechaObjetivo = limpiar($_POST["fecha_objetivo"] ?? "");
        $estado = limpiar($_POST["estado"] ?? "");
        $evidencia = limpiar($_POST["evidencia"] ?? "");

        if ($rid !== "") {
            if ($estrategia === "" || $estado === "") {
                $mensaje = "⚠️ Completa al menos: Riesgo, Estrategia y Estado.";
                $modoNuevo = true;
            } else {
                if (!isset($riesgosMap[$rid])) {
                    $mensaje = "⚠️ No se encontró el riesgo seleccionado (RID inválido).";
                    $modoNuevo = true;
                } else {
                    $tid = generarTID($tratRaw);
                    $fechaRegistro = date("Y-m-d");

                    $info = $riesgosMap[$rid];
                    $riesgoNom = $info["riesgo"];
                    $activoNom = $info["activo"];

                    $registro = implode("|", [
                        $tid,
                        $rid,
                        $riesgoNom,
                        $activoNom,
                        $estrategia,
                        $controles,
                        $responsable,
                        $fechaObjetivo,
                        $estado,
                        $evidencia,
                        $fechaRegistro
                    ]);

                    file_put_contents($archivoTrat, $registro . PHP_EOL, FILE_APPEND);

                    // ✅ Si lo creas directamente como Implementado => archivar de una
                    if (strtolower($estado) === "finalizado") {
                        $cierre = archivarNeutralizado($tid, $rid, $archivoTrat, $archivoRiesgos, $archivoTratHist, $archivoRiesgosHist);
                        $mensaje = "✅ Tratamiento creado como Implementado. Movido a historial (cierre: $cierre).";
                    } else {
                        $mensaje = "✅ Tratamiento registrado: $tid (para $rid)";
                    }

                    $modoNuevo = false;

                    // recargar
                    $riesgosMap = leerRiesgos($archivoRiesgos);
                    $tratRaw = leerLineas($archivoTrat);
                    list($tratLista, $tratByRid) = buildTratamientos($tratRaw);
                }
            }
        }
    }
}

/* ===== Pre-carga para formulario de edición ===== */
$editTrat = null;
if ($modoEditarTrat) {
    $tid = limpiar($tidEdit);
    foreach($tratLista as $t){
        if ($t["tid"] === $tid){
            $editTrat = $t;
            break;
        }
    }
    if (!$editTrat) {
        $mensaje = "⚠️ No se encontró el tratamiento para editar.";
        $modoEditarTrat = false;
    } else {
        $modoNuevo = false;
    }
}

/* ===== Pendientes ===== */
$pendientes = [];
foreach ($riesgosMap as $rid => $r) {
    if (!isset($tratByRid[$rid])) {
        $estadoActivo = "Desconocido";
        if (isset($activosMap[$r["activo"]])) {
            $estadoActivo = $activosMap[$r["activo"]]["estado"];
        }
        $r["estado_activo"] = $estadoActivo;
        $pendientes[] = $r;
    }
}
usort($pendientes, function($a,$b){
    return ((int)$b["r"]) <=> ((int)$a["r"]);
});

/* ===== Historial ===== */
$histTratRaw = leerLineas($archivoTratHist);
$histRiesRaw = leerLineas($archivoRiesgosHist);

// Parse historial de tratamientos (mismo parse que normal + campo extra al final)
$histTrat = [];
foreach ($histTratRaw as $l) {
    if (trim($l)==="") continue;
    // quitamos extras al final para parsear, pero guardamos cierre si viene
    $cierre = "";
    if (strpos($l, "|Cierre:") !== false) {
        $parts = explode("|Cierre:", $l);
        $lBase = $parts[0];
        $cierre = trim($parts[1]);
    } else {
        $lBase = $l;
    }
    $t = parseTratamientoLinea($lBase);
    if ($t) {
        $t["cierre"] = $cierre;
        $histTrat[] = $t;
    }
}

// Parse historial riesgos (solo mostrar)
$histRies = [];
foreach ($histRiesRaw as $l) {
    if (trim($l)==="") continue;
    $d = explode("|", $l);
    if (count($d) >= 13 && preg_match('/^R-\d+$/', $d[0])) {
        $neutral = "";
        $por = "";
        foreach ($d as $x) {
            if (str_starts_with($x, "Neutralizado:")) $neutral = str_replace("Neutralizado:", "", $x);
            if (str_starts_with($x, "Por:")) $por = str_replace("Por:", "", $x);
        }

        $histRies[] = [
            "rid" => $d[0],
            "riesgo" => $d[1],
            "activo" => $d[3],
            "r" => $d[10],
            "nivel" => $d[11],
            "fecha" => $d[12],
            "neutralizado" => $neutral,
            "por" => $por,
        ];
    }
}
?>

<?php include 'includes/nav.php'; ?>

<div class="container">
  <div class="card">

    <div class="page-header">
      <div>
        <h2 class="page-title">🛠️ Tratamiento del Riesgo</h2>
        <p class="subtitle justify">
          Si el estado pasa a <b>Finalizado</b>, el tratamiento y su riesgo se mueven automáticamente al <b>historial de riesgos neutralizados</b>.
        </p>
      </div>
      <div class="page-actions">
        <a href="tratamiento.php"><button class="btn" type="button">Ver</button></a>
        <a href="tratamiento.php?new=1"><button class="btn btn-primary" type="button">➕ Nuevo tratamiento</button></a>
      </div>
    </div>

    <?php if ($mensaje !== ""): ?>
      <div class="alert <?php echo (str_starts_with($mensaje, "✅") ? "ok" : "warn"); ?>">
        <b><?php echo htmlspecialchars($mensaje); ?></b>
      </div>
    <?php endif; ?>

    <?php if (count($riesgosMap) === 0 && count($tratLista) === 0): ?>
      <div class="alert warn">
        <b>⚠️ No hay riesgos activos ni tratamientos activos.</b>
      </div>
    <?php else: ?>

      <?php if ($modoEditarTrat && $editTrat): ?>
        <div class="card">
          <h3>✏️ Editar tratamiento <?php echo htmlspecialchars($editTrat["tid"]); ?></h3>

          <form method="post">
            <input type="hidden" name="modo_trat" value="edit">
            <input type="hidden" name="tid" value="<?php echo htmlspecialchars($editTrat["tid"]); ?>">

            <div class="grid">
              <div class="col-6">
                <span class="label">Tratamiento (ID)</span>
                <input class="input" type="text" value="<?php echo htmlspecialchars($editTrat["tid"]); ?>" disabled>
              </div>

              <div class="col-6">
                <span class="label">Riesgo asociado (solo lectura)</span>
                <input class="input" type="text"
                       value="<?php
                         $txt = $editTrat["rid"] !== "" ? ($editTrat["rid"] . " | ") : "";
                         $txt .= $editTrat["riesgo"];
                         echo htmlspecialchars($txt);
                       ?>"
                       disabled>
              </div>

              <div class="col-4">
                <span class="label">Estrategia (*)</span>
                <select class="input" name="estrategia" required>
                  <?php
                    $e = $editTrat["estrategia"];
                    $ops = ["Mitigar","Transferir","Aceptar","Evitar"];
                    echo "<option value=''>-- Selecciona --</option>";
                    foreach($ops as $o){
                      $sel = (strtolower($e)===strtolower($o)) ? "selected" : "";
                      echo "<option $sel>".htmlspecialchars($o)."</option>";
                    }
                  ?>
                </select>
              </div>

              <div class="col-4">
                <span class="label">Estado (*)</span>
                <select class="input" name="estado" required>
                  <?php
                    $st = $editTrat["estado"];
                    $ops = ["Pendiente","En progreso","Implementado","Finalizado"];
                    echo "<option value=''>-- Selecciona --</option>";
                    foreach($ops as $o){
                      $sel = (strtolower($st)===strtolower($o)) ? "selected" : "";
                      echo "<option $sel>".htmlspecialchars($o)."</option>";
                    }
                  ?>
                </select>
              </div>

              <div class="col-4">
                <span class="label">Fecha objetivo</span>
                <input class="input" type="date" name="fecha_objetivo" value="<?php echo htmlspecialchars($editTrat["fecha_objetivo"]); ?>">
              </div>

              <div class="col-6">
                <span class="label">Responsable</span>
                <input class="input" type="text" name="responsable" value="<?php echo htmlspecialchars($editTrat["responsable"]); ?>">
              </div>

              <div class="col-6">
                <span class="label">Evidencia / Observaciones</span>
                <input class="input" type="text" name="evidencia" value="<?php echo htmlspecialchars($editTrat["evidencia"]); ?>">
              </div>

              <div class="col-12">
                <span class="label">Controles / Medidas</span>
                <textarea class="input" name="controles"><?php echo htmlspecialchars($editTrat["controles"]); ?></textarea>
              </div>
            </div>

            <div class="page-actions">
              <button class="btn btn-primary" type="submit">Guardar cambios</button>
              <a href="tratamiento.php"><button class="btn" type="button">Cancelar</button></a>
            </div>
          </form>
          <p class="footer-note justify">
            ⚠️ Si cambias el estado a <b>Finalizado</b>, se moverá al historial y desaparecerá de las listas activas.
          </p>
        </div>
      <?php elseif ($modoNuevo): ?>
        <div class="card">
          <h3>➕ Configurar tratamiento</h3>

          <form method="post">
            <div class="grid">
              <div class="col-12">
                <span class="label">Riesgo priorizado (RID) (*)</span>
                <select class="input" name="rid" required>
                  <option value="">-- Selecciona un riesgo --</option>
                  <?php
                    $ridsOrden = array_keys($riesgosMap);
                    usort($ridsOrden, function($x,$y) use ($riesgosMap){
                        return ((int)$riesgosMap[$y]["r"]) <=> ((int)$riesgosMap[$x]["r"]);
                    });

                    foreach ($ridsOrden as $rid) {
                        $info = $riesgosMap[$rid];
                        $activo = $info["activo"];
                        $r = $info["r"];
                        $nivel = $info["nivel"];
                        $pii = $info["pii"];
                        $estadoActivo = isset($activosMap[$activo]) ? $activosMap[$activo]["estado"] : "Desconocido";
                        $pend = isset($tratByRid[$rid]) ? " (ya tiene tratamiento)" : " (pendiente)";

                        $label = $rid . " | " . $info["riesgo"] . " | Activo: " . $activo
                               . " | R=" . $r . " (" . $nivel . ") | PII: " . $pii
                               . " | Estado activo: " . $estadoActivo . $pend;

                        $sel = ($prefillRid !== "" && $prefillRid === $rid) ? "selected" : "";
                        echo "<option $sel value=\"" . htmlspecialchars($rid) . "\">" . htmlspecialchars($label) . "</option>";
                    }
                  ?>
                </select>
              </div>

              <div class="col-4">
                <span class="label">Estrategia (*)</span>
                <select class="input" name="estrategia" required>
                  <option value="">-- Selecciona --</option>
                  <option>Mitigar</option>
                  <option>Transferir</option>
                  <option>Aceptar</option>
                  <option>Evitar</option>
                </select>
              </div>

              <div class="col-4">
                <span class="label">Estado (*)</span>
                <select class="input" name="estado" required>
                  <option value="">-- Selecciona --</option>
                  <option>Pendiente</option>
                  <option>En progreso</option>
                  <option>Implementado</option>
                  <option>Finalizado</option>
                </select>
              </div>

              <div class="col-4">
                <span class="label">Fecha objetivo</span>
                <input class="input" type="date" name="fecha_objetivo">
              </div>

              <div class="col-6">
                <span class="label">Responsable</span>
                <input class="input" type="text" name="responsable">
              </div>

              <div class="col-6">
                <span class="label">Evidencia / Observaciones</span>
                <input class="input" type="text" name="evidencia">
              </div>

              <div class="col-12">
                <span class="label">Controles / Medidas</span>
                <textarea class="input" name="controles" placeholder="Ej: MFA, cifrado, backups, capacitación, políticas..."></textarea>
              </div>
            </div>

            <div class="page-actions">
              <button class="btn btn-primary" type="submit">Guardar tratamiento</button>
              <a href="tratamiento.php"><button class="btn" type="button">Cancelar</button></a>
            </div>
          </form>
        </div>
      <?php else: ?>
        <div class="alert">
          Para registrar un tratamiento, presiona <b>➕ Nuevo tratamiento</b>.
          Para finalizar y neutralizar, edita el tratamiento y pon estado <b>Implementado</b>.
        </div>
      <?php endif; ?>

      <hr class="hr-soft">

      <!-- Pendientes -->
      <h3>⏳ Riesgos pendientes de tratamiento</h3>
      <table class="table table-pendientes">
        <tr>
          <th>RID</th>
          <th>Riesgo</th>
          <th>Activo</th>
          <th>Estado del activo</th>
          <th>PII</th>
          <th>R</th>
          <th>Nivel</th>
          <th>Acción</th>
        </tr>
        <?php if (count($pendientes) === 0): ?>
          <tr><td colspan="8">🎉 No hay pendientes.</td></tr>
        <?php else: ?>
          <?php foreach ($pendientes as $p): ?>
            <tr>
              <td><b><?php echo htmlspecialchars($p["rid"]); ?></b></td>
              <td><?php echo htmlspecialchars($p["riesgo"]); ?></td>
              <td><?php echo htmlspecialchars($p["activo"]); ?></td>
              <td><span class="<?php echo badgeEstadoActivo($p["estado_activo"]); ?>"><?php echo htmlspecialchars($p["estado_activo"]); ?></span></td>
              <td><span class="badge <?php echo (strtolower($p["pii"])==="si" ? "badge-warn" : "badge-good"); ?>"><?php echo htmlspecialchars($p["pii"]); ?></span></td>
              <td><b><?php echo htmlspecialchars($p["r"]); ?></b></td>
              <td><span class="<?php echo badgeNivel($p["nivel"]); ?>"><?php echo htmlspecialchars($p["nivel"]); ?></span></td>
              <td>
                <a href="tratamiento.php?new=1&rid=<?php echo urlencode($p["rid"]); ?>">
                  <button class="btn btn-primary" type="button">🧩 Configurar</button>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </table>

      <hr class="hr-soft">

      <!-- Activos -->
      <h3>✅ Tratamientos configurados</h3>
      <table class="table <table class="table table-trat-activos>

        <tr>
          <th>ID</th>
          <th>RID</th>
          <th>Riesgo</th>
          <th>Activo</th>
          <th>Estrategia</th>
          <th>Controles / Medidas</th>
          <th>Responsable</th>
          <th>Fecha objetivo</th>
          <th>Estado</th>
          <th>Evidencia</th>
          <th>Registro</th>
          <th>Acciones</th>
        </tr>

        <?php if (count($tratLista) === 0): ?>
          <tr><td colspan="12">No hay tratamientos activos.</td></tr>
        <?php else: ?>
          <?php foreach ($tratLista as $t): ?>
            <tr>
              <td><b><?php echo htmlspecialchars($t["tid"]); ?></b></td>
              <td><?php echo htmlspecialchars($t["rid"]); ?></td>
              <td><?php echo htmlspecialchars($t["riesgo"]); ?><?php echo ($t["format"]==="legacy" ? " (legacy)" : ""); ?></td>
              <td><?php echo htmlspecialchars($t["activo"]); ?></td>
              <td><span class="badge"><?php echo htmlspecialchars($t["estrategia"]); ?></span></td>
              <td><?php echo htmlspecialchars($t["controles"]); ?></td>
              <td><?php echo htmlspecialchars($t["responsable"]); ?></td>
              <td><?php echo htmlspecialchars($t["fecha_objetivo"]); ?></td>
              <td><span class="<?php echo badgeEstado($t["estado"]); ?>"><?php echo htmlspecialchars($t["estado"]); ?></span></td>
              <td><?php echo htmlspecialchars($t["evidencia"]); ?></td>
              <td><?php echo htmlspecialchars($t["fecha_registro"]); ?></td>
              <td>
                <div class="actions">
                  <a href="tratamiento.php?edit=<?php echo urlencode($t["tid"]); ?>">
                    <button class="btn btn-sm" type="button">✏️ Editar</button>
                  </a>
                  <a href="tratamiento.php?delete=<?php echo urlencode($t["tid"]); ?>" onclick="return confirm('¿Eliminar el tratamiento <?php echo htmlspecialchars($t['tid']); ?>?');">
                    <button class="btn btn-danger btn-sm" type="button">🗑️ Borrar</button>
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </table>

      <hr class="hr-soft">

      <!-- Historial -->
      <h3>📚 Historial de riesgos neutralizados</h3>
      <p class="subtitle justify">
        Aquí quedan los tratamientos <b>Finalizados</b> y sus riesgos asociados. Ya no aparecen en listas activas.
      </p>

      <table class="table table-historial">
        <tr>
          <th>RID</th>
          <th>Riesgo</th>
          <th>Activo</th>
          <th>R</th>
          <th>Nivel</th>
          <th>Neutralizado</th>
          <th>Por tratamiento</th>
        </tr>
        <?php if (count($histRies) === 0): ?>
          <tr><td colspan="7">Aún no hay riesgos neutralizados.</td></tr>
        <?php else: ?>
          <?php foreach ($histRies as $h): ?>
            <tr>
              <td><b><?php echo htmlspecialchars($h["rid"]); ?></b></td>
              <td><?php echo htmlspecialchars($h["riesgo"]); ?></td>
              <td><?php echo htmlspecialchars($h["activo"]); ?></td>
              <td><b><?php echo htmlspecialchars($h["r"]); ?></b></td>
              <td><span class="<?php echo badgeNivel($h["nivel"]); ?>"><?php echo htmlspecialchars($h["nivel"]); ?></span></td>
              <td><?php echo htmlspecialchars($h["neutralizado"]); ?></td>
              <td><?php echo htmlspecialchars($h["por"]); ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </table>

    <?php endif; ?>

  </div>
</div>
