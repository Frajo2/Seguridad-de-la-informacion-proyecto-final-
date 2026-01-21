<?php
$archivoActivos = "datos/activos.txt";
$archivoRiesgos = "datos/riesgos.txt";

$modoNuevo = isset($_GET["new"]) && $_GET["new"] == "1";
$modoEditar = isset($_GET["edit"]) && $_GET["edit"] !== "";
$modoEliminar = isset($_GET["delete"]) && $_GET["delete"] !== "";

$mensaje = "";

function limpiar($texto) {
    $texto = trim($texto);
    $texto = str_replace(["|", "\r", "\n"], ["-", " ", " "], $texto);
    return $texto;
}

function nivelRiesgo($r) {
    if ($r <= 4) return "Bajo";
    if ($r <= 9) return "Medio";
    if ($r <= 16) return "Alto";
    return "Crítico";
}

function badgeNivel($n){
    $n2 = strtolower(trim($n));
    if ($n2 === "crítico" || $n2 === "critico") return "badge badge-bad";
    if ($n2 === "alto") return "badge badge-warn";
    if ($n2 === "medio") return "badge";
    return "badge badge-good";
}

function leerActivosSimple($archivoActivos){
    if (!file_exists($archivoActivos)) return [];
    $lineas = file($archivoActivos, FILE_IGNORE_NEW_LINES);
    $activos = [];
    foreach($lineas as $l){
        $d = explode("|", $l);
        if (count($d) === 12) { $d[]=$d[11]; $d[11]="Activo"; }
        if (count($d) < 13) continue;
        $activos[] = $d; // línea completa para el <select>
    }
    return $activos;
}

function leerRiesgos($archivoRiesgos){
    if (!file_exists($archivoRiesgos)) return [];
    $lineas = file($archivoRiesgos, FILE_IGNORE_NEW_LINES);
    $riesgos = [];
    foreach($lineas as $l){
        if (trim($l)==="") continue;
        $d = explode("|", $l);

        // Nuevo: 13 campos (RID + 12)
        if (count($d) >= 13 && preg_match('/^R-\d+$/', $d[0])) {
            $riesgos[$d[0]] = $d;
        } else {
            // Formato viejo (12 campos, sin ID) -> lo guardamos en lista "legacy"
            // viejo: riesgo|escenario|activo|crit|pii|p|impactoCIA|impactoDer|iFinal|r|nivel|fecha
            $riesgos["LEGACY_" . md5($l)] = $d;
        }
    }
    return $riesgos;
}

function escribirRiesgos($archivoRiesgos, $riesgos){
    $out = [];
    foreach($riesgos as $rid => $d){
        // Solo guardamos los que YA tienen RID real
        if (preg_match('/^R-\d+$/', $rid)) {
            $out[] = implode("|", $d);
        }
    }
    file_put_contents($archivoRiesgos, implode(PHP_EOL, $out) . (count($out) ? PHP_EOL : ""));
}

function generarRID($riesgos){
    $max = 0;
    foreach($riesgos as $rid => $d){
        if (preg_match('/^R-(\d+)$/', $rid, $m)) {
            $n = (int)$m[1];
            if ($n > $max) $max = $n;
        }
    }
    $nuevo = $max + 1;
    return "R-" . str_pad((string)$nuevo, 3, "0", STR_PAD_LEFT);
}

if (!is_dir("datos")) mkdir("datos");
if (!file_exists($archivoActivos)) file_put_contents($archivoActivos, "");
if (!file_exists($archivoRiesgos)) file_put_contents($archivoRiesgos, "");

$activos = leerActivosSimple($archivoActivos);
$riesgos = leerRiesgos($archivoRiesgos);

/* ===== Eliminar ===== */
if ($modoEliminar) {
    $rid = limpiar($_GET["delete"]);
    if (isset($riesgos[$rid]) && preg_match('/^R-\d+$/', $rid)) {
        unset($riesgos[$rid]);
        escribirRiesgos($archivoRiesgos, $riesgos);
        $mensaje = "✅ Riesgo eliminado: $rid";
    } else {
        $mensaje = "⚠️ No se pudo eliminar (solo se eliminan riesgos con ID R-xxx).";
    }
}

/* ===== Guardar (Nuevo o Editar) ===== */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $modo = limpiar($_POST["modo"] ?? "new"); // new / edit
    $rid = limpiar($_POST["rid"] ?? "");

    $riesgoNom = limpiar($_POST["riesgo"] ?? "");
    $escenario = limpiar($_POST["escenario"] ?? "");
    $p = (int)($_POST["p"] ?? 0);
    $impactoCIA = (int)($_POST["impacto_cia"] ?? 0);

    $activoLinea = $_POST["activo"] ?? "";
    $a = explode("|", $activoLinea);

    if (count($a) < 12) {
        $mensaje = "⚠️ No se pudo leer el activo. Registra activos primero.";
        $modoNuevo = ($modo === "new");
        $modoEditar = ($modo === "edit");
    } else {

        $activoNombre = $a[1];
        $crit = $a[9];
        $pii = $a[10];

        if ($riesgoNom === "" || $escenario === "" || $p < 1 || $p > 5 || $impactoCIA < 1 || $impactoCIA > 5) {
            $mensaje = "⚠️ Completa: Riesgo, Escenario, P (1–5) e Impacto CIA (1–5).";
            $modoNuevo = ($modo === "new");
            $modoEditar = ($modo === "edit");
        } else {

            $impactoDerechos = 0;
            if (strtolower(trim($pii)) === "si") {
                $impactoDerechos = (int)($_POST["impacto_derechos"] ?? 0);
                if ($impactoDerechos < 0) $impactoDerechos = 0;
                if ($impactoDerechos > 5) $impactoDerechos = 5;
            }

            $iFinal = max($impactoCIA, $impactoDerechos);
            $r = $p * $iFinal;
            $nivel = nivelRiesgo($r);
            $fecha = date("Y-m-d");

            if ($modo === "new") {
                $rid = generarRID($riesgos);
            } else {
                if (!preg_match('/^R-\d+$/', $rid) || !isset($riesgos[$rid])) {
                    $mensaje = "⚠️ No se pudo editar: riesgo no encontrado.";
                }
            }

            if ($mensaje === "") {
                // RID|riesgo|escenario|activo|criticidad|pii|p|impactoCIA|impactoDer|iFinal|r|nivel|fecha
                $registro = [
                    $rid, $riesgoNom, $escenario, $activoNombre, $crit, $pii,
                    (string)$p, (string)$impactoCIA, (string)$impactoDerechos, (string)$iFinal,
                    (string)$r, $nivel, $fecha
                ];

                $riesgos[$rid] = $registro;
                escribirRiesgos($archivoRiesgos, $riesgos);

                $mensaje = ($modo === "new") ? "✅ Riesgo registrado: $rid" : "✅ Riesgo actualizado: $rid";
                $modoNuevo = false;
                $modoEditar = false;
            }
        }
    }
}

/* ===== Pre-cargar para editar ===== */
$edit = null;
if ($modoEditar) {
    $ridEdit = limpiar($_GET["edit"]);
    if (isset($riesgos[$ridEdit]) && preg_match('/^R-\d+$/', $ridEdit)) {
        $edit = $riesgos[$ridEdit];
    } else {
        $mensaje = "⚠️ Solo se pueden editar riesgos con ID R-xxx (los viejos no tienen ID).";
        $modoEditar = false;
    }
}

/* ===== Construir lista para tabla (solo riesgos con RID real) ===== */
$lista = [];
foreach($riesgos as $k => $d){
    if (preg_match('/^R-\d+$/', $k)) $lista[] = $d;
}
usort($lista, fn($x,$y) => ((int)$y[10]) <=> ((int)$x[10]));
?>

<?php include 'includes/nav.php'; ?>

<div class="container">
  <div class="card">

    <div class="page-header">
      <div>
        <h2 class="page-title">⚠️ Evaluación y Priorización de Riesgos</h2>
        <p class="subtitle justify">
          Ahora puedes <b>editar</b> y <b>eliminar</b> riesgos (con ID R-xxx). R = P×I y se clasifica por nivel.
        </p>
      </div>
      <div class="page-actions">
        <a href="riesgos.php"><button class="btn" type="button">Ver tabla</button></a>
        <a href="riesgos.php?new=1"><button class="btn btn-primary" type="button">➕ Nuevo riesgo</button></a>
      </div>
    </div>

    <?php if ($mensaje !== ""): ?>
      <div class="alert <?php echo (str_starts_with($mensaje, "✅") ? "ok" : "warn"); ?>">
        <b><?php echo htmlspecialchars($mensaje); ?></b>
      </div>
    <?php endif; ?>

    <?php if (count($activos) === 0): ?>
      <div class="alert warn">
        <b>⚠️ No hay activos registrados.</b> Primero crea uno en <a href="activos.php?new=1">➕ Nuevo activo</a>.
      </div>
    <?php else: ?>

      <?php if ($modoNuevo || $modoEditar): ?>
        <div class="card">
          <h3><?php echo $modoEditar ? "✏️ Editar riesgo" : "➕ Nuevo riesgo"; ?></h3>

          <form method="post">
            <input type="hidden" name="modo" value="<?php echo $modoEditar ? "edit" : "new"; ?>">
            <input type="hidden" name="rid" value="<?php echo htmlspecialchars($modoEditar ? $edit[0] : ""); ?>">

            <div class="grid">
              <div class="col-12">
                <span class="label">Activo asociado (*)</span>
                <select class="input" name="activo" required>
                  <?php
                  $activoSel = $modoEditar ? $edit[3] : "";
                  foreach ($activos as $a) {
                      $label = $a[1] . " (Criticidad: " . $a[9] . ", PII: " . $a[10] . ")";
                      $selected = ($modoEditar && $a[1] === $activoSel) ? "selected" : "";
                      echo '<option '.$selected.' value="' . htmlspecialchars(implode("|", $a)) . '">' . htmlspecialchars($label) . '</option>';
                  }
                  ?>
                </select>
              </div>

              <div class="col-6">
                <span class="label">Riesgo identificado (*)</span>
                <input class="input" type="text" name="riesgo" required value="<?php echo htmlspecialchars($modoEditar ? $edit[1] : ""); ?>">
              </div>

              <div class="col-6">
                <span class="label">Probabilidad P (1–5) (*)</span>
                <input class="input" type="number" name="p" min="1" max="5" required value="<?php echo htmlspecialchars($modoEditar ? $edit[6] : ""); ?>">
              </div>

              <div class="col-12">
                <span class="label">Descripción del escenario (*)</span>
                <textarea class="input" name="escenario" required><?php echo htmlspecialchars($modoEditar ? $edit[2] : ""); ?></textarea>
              </div>

              <div class="col-6">
                <span class="label">Impacto CIA (1–5) (*)</span>
                <input class="input" type="number" name="impacto_cia" min="1" max="5" required value="<?php echo htmlspecialchars($modoEditar ? $edit[7] : ""); ?>">
              </div>

              <div class="col-6">
                <span class="label">Impacto derechos/libertades (0–5) (solo si PII=Si)</span>
                <input class="input" type="number" name="impacto_derechos" min="0" max="5" value="<?php echo htmlspecialchars($modoEditar ? $edit[8] : "0"); ?>">
              </div>
            </div>

            <div class="page-actions">
              <button class="btn btn-primary" type="submit"><?php echo $modoEditar ? "Guardar cambios" : "Evaluar riesgo"; ?></button>
              <a href="riesgos.php"><button class="btn" type="button">Cancelar</button></a>
            </div>
          </form>
        </div>
      <?php else: ?>
        <div class="alert">
          Para crear un riesgo, presiona <b>➕ Nuevo riesgo</b>. Para editar/eliminar, usa los botones en la tabla.
        </div>
      <?php endif; ?>

      <hr class="hr-soft">

      <h3>Listado priorizado</h3>

      <table class="table table-riesgos">
        <tr>
          <th>Prioridad</th>
          <th>ID</th>
          <th>Riesgo</th>
          <th>Escenario</th>
          <th>P</th>
          <th>I</th>
          <th>R</th>
          <th>Nivel</th>
          <th>Activo</th>
          <th>PII</th>
          <th>Fecha</th>
          <th>Acciones</th>
        </tr>

        <?php
        $prio = 1;
        foreach ($lista as $d) {
            // d indices:
            // 0 rid, 1 riesgo, 2 escenario, 3 activo, 4 crit, 5 pii, 6 p, 7 impCIA, 8 impDer, 9 iFinal, 10 r, 11 nivel, 12 fecha
            $rid = $d[0];
            $riesgoNom = $d[1];
            $escenario = $d[2];
            $activo = $d[3];
            $pii = $d[5];
            $p = $d[6];
            $iFinal = $d[9];
            $r = $d[10];
            $nivel = $d[11];
            $fecha = $d[12];

            echo "<tr>";
            echo "<td><b>$prio</b></td>";
            echo "<td><b>" . htmlspecialchars($rid) . "</b></td>";
            echo "<td>" . htmlspecialchars($riesgoNom) . "</td>";
            echo "<td>" . htmlspecialchars($escenario) . "</td>";
            echo "<td>" . htmlspecialchars($p) . "</td>";
            echo "<td>" . htmlspecialchars($iFinal) . "</td>";
            echo "<td><b>" . htmlspecialchars($r) . "</b></td>";
            echo "<td><span class='" . badgeNivel($nivel) . "'>" . htmlspecialchars($nivel) . "</span></td>";
            echo "<td>" . htmlspecialchars($activo) . "</td>";
            echo "<td><span class='badge " . (strtolower($pii)==="si" ? "badge-warn" : "badge-good") . "'>" . htmlspecialchars($pii) . "</span></td>";
            echo "<td>" . htmlspecialchars($fecha) . "</td>";

            echo "<td><div class='actions'>";
            echo "<a href='riesgos.php?edit=" . urlencode($rid) . "'><button class='btn btn-sm' type='button'>✏️ Editar</button></a>";
            echo "<a href='riesgos.php?delete=" . urlencode($rid) . "' onclick='return confirm(\"¿Eliminar el riesgo $rid?\")'><button class='btn btn-danger btn-sm' type='button'>🗑️ Eliminar</button></a>";
            echo "</div></td>";

            echo "</tr>";

            $prio++;
        }
        ?>
      </table>

      <p class="footer-note justify">
        Nota: Los riesgos guardados con ID R-xxx soportan edición/eliminación. Si tienes riesgos viejos sin ID, los recreas o los migramos.
      </p>

    <?php endif; ?>

  </div>
</div>
