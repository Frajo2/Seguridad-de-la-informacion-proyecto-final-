<?php
$archivo = "datos/activos.txt";

$modoNuevo = isset($_GET["new"]) && $_GET["new"] == "1";
$modoEditar = isset($_GET["edit"]) && $_GET["edit"] !== "";
$modoEliminar = isset($_GET["delete"]) && $_GET["delete"] !== "";

$mensaje = "";

function limpiar($texto) {
    $texto = trim($texto);
    $texto = str_replace(["|", "\r", "\n"], ["-", " ", " "], $texto);
    return $texto;
}

function leerActivos($archivo) {
    if (!file_exists($archivo)) return [];
    $lineas = file($archivo, FILE_IGNORE_NEW_LINES);

    $activos = [];
    foreach ($lineas as $l) {
        if (trim($l) === "") continue;
        $d = explode("|", $l);

        // Soportar formato viejo (12 campos) sin Estado
        // viejo: ... | PII | Fecha
        // nuevo: ... | PII | Estado | Fecha
        if (count($d) === 12) {
            $d[] = $d[11];      // mueve Fecha a final
            $d[11] = "Activo";  // inserta Estado
        }

        if (count($d) < 13) continue;

        $activos[$d[0]] = $d;
    }
    return $activos;
}

function escribirActivos($archivo, $activos) {
    $out = [];
    foreach ($activos as $id => $d) {
        $out[] = implode("|", $d);
    }
    file_put_contents($archivo, implode(PHP_EOL, $out) . (count($out) ? PHP_EOL : ""));
}

function generarID($activos) {
    $max = 0;
    foreach ($activos as $id => $d) {
        if (preg_match('/A-(\d+)/', $id, $m)) {
            $n = (int)$m[1];
            if ($n > $max) $max = $n;
        }
    }
    $nuevo = $max + 1;
    return "A-" . str_pad((string)$nuevo, 3, "0", STR_PAD_LEFT);
}

function badgeCriticidad($c){
    $c2 = strtolower(trim($c));
    if ($c2 === "crítica" || $c2 === "critica") return "badge badge-bad";
    if ($c2 === "alta") return "badge badge-warn";
    if ($c2 === "media") return "badge";
    return "badge badge-good";
}

function badgeEstado($e){
    $e2 = strtolower(trim($e));
    if ($e2 === "activo") return "badge badge-good";
    return "badge badge-bad";
}

if (!is_dir("datos")) mkdir("datos");
if (!file_exists($archivo)) file_put_contents($archivo, "");

$activos = leerActivos($archivo);

/* ===== Eliminar ===== */
if ($modoEliminar) {
    $id = limpiar($_GET["delete"]);
    if (isset($activos[$id])) {
        unset($activos[$id]);
        escribirActivos($archivo, $activos);
        $mensaje = "✅ Activo eliminado: $id";
    } else {
        $mensaje = "⚠️ No se encontró el activo a eliminar.";
    }
}

/* ===== Guardar (Nuevo o Editar) ===== */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = limpiar($_POST["id"] ?? "");

    $nombre = limpiar($_POST["nombre"] ?? "");
    $tipo = limpiar($_POST["tipo"] ?? "");
    $descripcion = limpiar($_POST["descripcion"] ?? "");
    $ubicacion = limpiar($_POST["ubicacion"] ?? "");
    $propietario = limpiar($_POST["propietario"] ?? "");
    $responsable = limpiar($_POST["responsable"] ?? "");
    $dependencias = limpiar($_POST["dependencias"] ?? "");
    $categoria = limpiar($_POST["categoria"] ?? "");
    $criticidad = limpiar($_POST["criticidad"] ?? "");
    $pii = limpiar($_POST["pii"] ?? "No");
    $estado = limpiar($_POST["estado"] ?? "Activo");

    $esEdicion = (isset($_POST["modo"]) && $_POST["modo"] === "edit");

    if ($nombre === "" || $tipo === "" || $categoria === "" || $criticidad === "") {
        $mensaje = "⚠️ Completa al menos: Nombre, Tipo, Categoría y Criticidad CIA.";
        $modoNuevo = !$esEdicion;
        $modoEditar = $esEdicion;
    } else {
        if (!$esEdicion) {
            $id = generarID($activos);
        } else {
            if ($id === "" || !isset($activos[$id])) {
                $mensaje = "⚠️ No se pudo editar: activo no encontrado.";
                $modoNuevo = false;
                $modoEditar = false;
            }
        }

        if ($mensaje === "") {
            $fecha = date("Y-m-d");

            $registro = [
                $id, $nombre, $tipo, $descripcion, $ubicacion, $propietario,
                $responsable, $dependencias, $categoria, $criticidad, $pii, $estado, $fecha
            ];

            $activos[$id] = $registro;
            escribirActivos($archivo, $activos);

            $mensaje = $esEdicion ? "✅ Activo actualizado: $id" : "✅ Activo registrado: $id";
            $modoNuevo = false;
            $modoEditar = false;
        }
    }
}

/* ===== Pre-cargar datos para editar ===== */
$editData = null;
if ($modoEditar) {
    $idEdit = limpiar($_GET["edit"]);
    if (isset($activos[$idEdit])) {
        $editData = $activos[$idEdit];
    } else {
        $mensaje = "⚠️ No se encontró el activo para editar.";
        $modoEditar = false;
    }
}
?>

<?php include 'includes/nav.php'; ?>

<div class="container">
  <div class="card">

    <div class="page-header">
      <div>
        <h2 class="page-title">📦 Inventario y Clasificación de Activos</h2>
        <p class="subtitle justify">
          Ahora puedes <b>editar</b> y <b>eliminar</b> activos, y marcar el estado <b>Activo/Inactivo</b>.
        </p>
      </div>
      <div class="page-actions">
        <a href="activos.php"><button class="btn" type="button">Ver tabla</button></a>
        <a href="activos.php?new=1"><button class="btn btn-primary" type="button">➕ Nuevo activo</button></a>
      </div>
    </div>

    <?php if ($mensaje !== ""): ?>
      <div class="alert <?php echo (str_starts_with($mensaje, "✅") ? "ok" : "warn"); ?>">
        <b><?php echo htmlspecialchars($mensaje); ?></b>
      </div>
    <?php endif; ?>

    <?php if ($modoNuevo || $modoEditar): ?>
      <div class="card">
        <h3><?php echo $modoEditar ? "✏️ Editar activo" : "➕ Nuevo activo"; ?></h3>

        <form method="post">
          <input type="hidden" name="modo" value="<?php echo $modoEditar ? "edit" : "new"; ?>">
          <input type="hidden" name="id" value="<?php echo htmlspecialchars($modoEditar ? $editData[0] : ""); ?>">

          <div class="grid">
            <div class="col-6">
              <span class="label">Nombre (*)</span>
              <input class="input" type="text" name="nombre" required value="<?php echo htmlspecialchars($modoEditar ? $editData[1] : ""); ?>">
            </div>

            <div class="col-6">
              <span class="label">Tipo (*)</span>
              <select class="input" name="tipo" required>
                <?php
                  $tipoSel = $modoEditar ? $editData[2] : "";
                  $tipos = ["", "Hardware", "Software", "Datos", "Servicio", "Proceso"];
                  foreach ($tipos as $t) {
                    $label = $t === "" ? "-- Selecciona --" : $t;
                    $sel = ($t !== "" && $t === $tipoSel) ? "selected" : "";
                    echo "<option value=\"" . htmlspecialchars($t) . "\" $sel>" . htmlspecialchars($label) . "</option>";
                  }
                ?>
              </select>
            </div>

            <div class="col-12">
              <span class="label">Descripción</span>
              <input class="input" type="text" name="descripcion" value="<?php echo htmlspecialchars($modoEditar ? $editData[3] : ""); ?>">
            </div>

            <div class="col-6">
              <span class="label">Ubicación</span>
              <input class="input" type="text" name="ubicacion" value="<?php echo htmlspecialchars($modoEditar ? $editData[4] : ""); ?>">
            </div>

            <div class="col-6">
              <span class="label">Dependencias</span>
              <input class="input" type="text" name="dependencias" value="<?php echo htmlspecialchars($modoEditar ? $editData[7] : ""); ?>">
            </div>

            <div class="col-6">
              <span class="label">Propietario</span>
              <input class="input" type="text" name="propietario" value="<?php echo htmlspecialchars($modoEditar ? $editData[5] : ""); ?>">
            </div>

            <div class="col-6">
              <span class="label">Responsable técnico</span>
              <input class="input" type="text" name="responsable" value="<?php echo htmlspecialchars($modoEditar ? $editData[6] : ""); ?>">
            </div>

            <div class="col-4">
              <span class="label">Categoría (*)</span>
              <select class="input" name="categoria" required>
                <?php
                  $catSel = $modoEditar ? $editData[8] : "";
                  $cats = ["", "Soporte", "Misional", "Crítico"];
                  foreach ($cats as $c) {
                    $label = $c === "" ? "-- Selecciona --" : $c;
                    $sel = ($c !== "" && $c === $catSel) ? "selected" : "";
                    echo "<option value=\"" . htmlspecialchars($c) . "\" $sel>" . htmlspecialchars($label) . "</option>";
                  }
                ?>
              </select>
            </div>

            <div class="col-4">
              <span class="label">Criticidad CIA (*)</span>
              <select class="input" name="criticidad" required>
                <?php
                  $critSel = $modoEditar ? $editData[9] : "";
                  $crits = ["", "Baja", "Media", "Alta", "Crítica"];
                  foreach ($crits as $c) {
                    $label = $c === "" ? "-- Selecciona --" : $c;
                    $sel = ($c !== "" && $c === $critSel) ? "selected" : "";
                    echo "<option value=\"" . htmlspecialchars($c) . "\" $sel>" . htmlspecialchars($label) . "</option>";
                  }
                ?>
              </select>
            </div>

            <div class="col-4">
              <span class="label">PII</span>
              <select class="input" name="pii">
                <?php
                  $piiSel = $modoEditar ? $editData[10] : "No";
                  echo "<option " . ($piiSel==="No" ? "selected" : "") . ">No</option>";
                  echo "<option " . ($piiSel==="Si" ? "selected" : "") . ">Si</option>";
                ?>
              </select>
            </div>

            <div class="col-4">
              <span class="label">Estado del activo</span>
              <select class="input" name="estado">
                <?php
                  $estSel = $modoEditar ? $editData[11] : "Activo";
                  echo "<option " . (strtolower($estSel)==="activo" ? "selected" : "") . ">Activo</option>";
                  echo "<option " . (strtolower($estSel)==="inactivo" ? "selected" : "") . ">Inactivo</option>";
                ?>
              </select>
            </div>
          </div>

          <div class="page-actions">
            <button class="btn btn-primary" type="submit"><?php echo $modoEditar ? "Guardar cambios" : "Guardar activo"; ?></button>
            <a href="activos.php"><button class="btn" type="button">Cancelar</button></a>
          </div>
        </form>
      </div>
    <?php else: ?>
      <div class="alert">
        Para registrar un activo, presiona <b>➕ Nuevo activo</b>. Para editar/eliminar, usa los botones en la tabla.
      </div>
    <?php endif; ?>

    <hr class="hr-soft">

    <h3>Activos registrados</h3>

    <table class="table table-compact">
      <tr>
        <th>ID</th>
        <th>Nombre</th>
        <th>Tipo</th>
        <th>Categoría</th>
        <th>Criticidad</th>
        <th>PII</th>
        <th>Estado</th>
        <th>Ubicación</th>
        <th>Dependencias</th>
        <th>Actualización</th>
        <th>Acciones</th>
      </tr>

      <?php
      foreach ($activos as $id => $d) {
          // d: 0..12
          $nombre = $d[1];
          $tipo = $d[2];
          $ubic = $d[4];
          $dep = $d[7];
          $cat = $d[8];
          $crit = $d[9];
          $pii = $d[10];
          $estado = $d[11];
          $fecha = $d[12];

          echo "<tr>";
          echo "<td>" . htmlspecialchars($id) . "</td>";
          echo "<td><b>" . htmlspecialchars($nombre) . "</b></td>";
          echo "<td>" . htmlspecialchars($tipo) . "</td>";
          echo "<td><span class='badge'>" . htmlspecialchars($cat) . "</span></td>";
          echo "<td><span class='" . badgeCriticidad($crit) . "'>" . htmlspecialchars($crit) . "</span></td>";
          echo "<td><span class='badge " . (strtolower($pii) === "si" ? "badge-warn" : "badge-good") . "'>" . htmlspecialchars($pii) . "</span></td>";
          echo "<td><span class='" . badgeEstado($estado) . "'>" . htmlspecialchars($estado) . "</span></td>";
          echo "<td>" . htmlspecialchars($ubic) . "</td>";
          echo "<td>" . htmlspecialchars($dep) . "</td>";
          echo "<td>" . htmlspecialchars($fecha) . "</td>";

          echo "<td>";
          echo "<div class='actions'>";
          echo "<a href='activos.php?edit=" . urlencode($id) . "'><button class='btn btn-sm' type='button'>✏️ Editar</button></a>";
          echo "<a href='activos.php?delete=" . urlencode($id) . "' onclick='return confirm(\"¿Eliminar el activo $id?\")'><button class='btn btn-danger btn-sm' type='button'>🗑️ Eliminar</button></a>";
          echo "</div>";
          echo "</td>";

          echo "</tr>";
      }
      ?>
    </table>

    <p class="footer-note justify">
      Tip: Si un activo ya no se usa, mejor marcarlo <b>Inactivo</b> (queda evidencia) antes que borrarlo, a menos que sea un error.
    </p>

  </div>
</div>
