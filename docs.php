<?php
require __DIR__ . "/config.php";
require __DIR__ . "/includes/subida_juego.php"; // para leer los límites y extensiones reales

$titulo = "GameHub - Documentación";

// Extensiones permitidas agrupadas (lo que no esté en un grupo cae en "Otras")
$grupos = [
  "Páginas y código" => [
    "html",
    "htm",
    "js",
    "mjs",
    "css",
    "json",
    "txt",
    "xml",
    "csv",
    "map",
  ],
  
  "Imágenes" => [
    "png", 
    "jpg", 
    "jpeg", 
    "gif", 
    "webp", 
    "svg", 
    "ico", 
    "bmp",
  ],
  
  "Audio y video" => [
    "mp3", 
    "ogg", 
    "wav", 
    "m4a", 
    "mp4", 
    "webm", 
    "ogv",
  ],
  
  "Fuentes y recursos" => [
    "ttf",
    "otf",
    "woff",
    "woff2",
    "fnt",
    "atlas",
    "glb",
    "gltf",
    "tmj",
    "tmx",
    "tsx",
  ],
  
  "Motores (Godot / Unity)" => [
    "wasm",
    "data",
    "pck",
    "bin",
    "mem",
    "unityweb",
    "br",
    "gz",
  ],
];
$usadas = array_merge(...array_values($grupos));
$otras = array_values(array_diff(SUBIDA_EXT_PERMITIDAS, $usadas));
if ($otras) {
  $grupos["Otras"] = $otras;
}

// ---- Fragmentos de código ----
$code_html = <<<'EOT'
// Envoltorio recomendado: el juego funciona dentro y fuera de GameHub
const Guardado = {
  clave: 'MIJUEGO_progreso',   // nombre único para el modo local
  async cargar() {
    try { if (window.GameHub) return await GameHub.cargarProgreso();
          return JSON.parse(localStorage.getItem(this.clave)); } catch (e) { return null; }
  },
  async guardar(datos) {
    try { if (window.GameHub) return await GameHub.guardarProgreso(datos);
          localStorage.setItem(this.clave, JSON.stringify(datos)); } catch (e) {}
  },
  async puntaje(n) {
    try { if (window.GameHub) return await GameHub.guardarPuntaje(n); } catch (e) {}
    return { ok: true, origen: 'local', mejor: n, esRecord: false };
  },
  async ranking() {
    try { if (window.GameHub) return await GameHub.obtenerRanking(); } catch (e) {}
    return { ranking: [], mejor: null, origen: 'local' };
  }
};

// Uso
const datos = await Guardado.cargar();           // objeto o null
if (datos) { nivel = datos.nivel; oro = datos.oro; }
Guardado.guardar({ nivel: 5, vidas: 3, oro: 250 });   // en momentos importantes
const r = await Guardado.puntaje(1200);               // al terminar la partida
EOT;

$code_godot = <<<'EOT'
extends Node
## Autoload "GameHubSDK": puente entre Godot y el SDK de GameHub.
## En el navegador usa window.GameHub; en el editor guarda en user:// para poder probar.

signal progreso_cargado(datos: Dictionary)
signal ranking_cargado(filas: Array, mejor: Variant)

const ARCHIVO_LOCAL := "user://progreso.json"

var _web := OS.has_feature("web")
var _cb_cargar: JavaScriptObject
var _cb_ranking: JavaScriptObject


func _ready() -> void:
	if not _web:
		return
	JavaScriptBridge.eval("""
		window.GH_cargar = function (cb) {
			if (!window.GameHub) { cb('null'); return; }
			GameHub.cargarProgreso().then(function (d) { cb(JSON.stringify(d)); }, function () { cb('null'); });
		};
		window.GH_guardar = function (json) { if (window.GameHub) GameHub.guardarProgreso(JSON.parse(json)); };
		window.GH_puntaje = function (n) { if (window.GameHub) GameHub.guardarPuntaje(n); };
		window.GH_ranking = function (cb) {
			if (!window.GameHub) { cb('null'); return; }
			GameHub.obtenerRanking().then(function (r) { cb(JSON.stringify(r)); }, function () { cb('null'); });
		};
	""", true)
	_cb_cargar = JavaScriptBridge.create_callback(_on_cargar)
	_cb_ranking = JavaScriptBridge.create_callback(_on_ranking)


func cargar_progreso() -> void:
	if _web:
		JavaScriptBridge.get_interface("window").GH_cargar(_cb_cargar)
		return
	var datos := {}
	if FileAccess.file_exists(ARCHIVO_LOCAL):
		var p = JSON.parse_string(FileAccess.get_file_as_string(ARCHIVO_LOCAL))
		if p is Dictionary:
			datos = p
	call_deferred("emit_signal", "progreso_cargado", datos)


func guardar_progreso(datos: Dictionary) -> void:
	var json := JSON.stringify(datos)
	if _web:
		JavaScriptBridge.get_interface("window").GH_guardar(json)
		return
	var f := FileAccess.open(ARCHIVO_LOCAL, FileAccess.WRITE)
	if f:
		f.store_string(json)


func guardar_puntaje(puntaje: int) -> void:
	if _web:
		JavaScriptBridge.get_interface("window").GH_puntaje(maxi(0, puntaje))
	else:
		print("[GameHub local] puntaje: ", puntaje)


func cargar_ranking() -> void:
	if _web:
		JavaScriptBridge.get_interface("window").GH_ranking(_cb_ranking)
		return
	call_deferred("emit_signal", "ranking_cargado", [], null)


func _on_cargar(args: Array) -> void:
	var p = JSON.parse_string(str(args[0]))
	progreso_cargado.emit(p if p is Dictionary else {})


func _on_ranking(args: Array) -> void:
	var p = JSON.parse_string(str(args[0]))
	if p is Dictionary:
		ranking_cargado.emit(p.get("ranking", []), p.get("mejor"))
	else:
		ranking_cargado.emit([], null)
EOT;

$code_godot_uso = <<<'EOT'
# En project.godot (sección [autoload]):  GameHubSDK="*res://gamehub.gd"

func _ready() -> void:
	GameHubSDK.progreso_cargado.connect(_on_progreso)
	GameHubSDK.cargar_progreso()               # responde por la señal; {} si no hay progreso

func _on_progreso(datos: Dictionary) -> void:
	nivel = int(datos.get("nivel", 1))

func al_subir_de_nivel() -> void:
	GameHubSDK.guardar_progreso({"nivel": nivel, "monedas": monedas})

func al_terminar_partida() -> void:
	GameHubSDK.guardar_puntaje(puntos)
EOT;

$code_unity_jslib = <<<'EOT'
// Assets/Plugins/WebGL/GameHub.jslib
mergeInto(LibraryManager.library, {
  GameHub_GuardarProgreso: function (ptr) {
    if (window.GameHub) GameHub.guardarProgreso(JSON.parse(UTF8ToString(ptr)));
  },
  GameHub_GuardarPuntaje: function (puntaje) {
    if (window.GameHub) GameHub.guardarPuntaje(puntaje);
  },
  GameHub_CargarProgreso: function (objPtr, metodoPtr) {
    var obj = UTF8ToString(objPtr), metodo = UTF8ToString(metodoPtr);
    var enviar = function (d) { window.unityInstance.SendMessage(obj, metodo, JSON.stringify(d || {})); };
    if (!window.GameHub) { enviar(null); return; }
    GameHub.cargarProgreso().then(enviar, function () { enviar(null); });
  }
});
EOT;

$code_unity_cs = <<<'EOT'
using System.Runtime.InteropServices;
using UnityEngine;

public class GameHubBridge : MonoBehaviour {
    [DllImport("__Internal")] private static extern void GameHub_GuardarProgreso(string json);
    [DllImport("__Internal")] private static extern void GameHub_GuardarPuntaje(int puntaje);
    [DllImport("__Internal")] private static extern void GameHub_CargarProgreso(string objeto, string metodo);

    public void Guardar(Datos d) {
#if UNITY_WEBGL && !UNITY_EDITOR
        GameHub_GuardarProgreso(JsonUtility.ToJson(d));
#endif
    }
    public void Cargar() {
#if UNITY_WEBGL && !UNITY_EDITOR
        GameHub_CargarProgreso(gameObject.name, "OnProgresoCargado");
#endif
    }
    // GameHub devuelve el JSON a este método (el nombre debe coincidir)
    public void OnProgresoCargado(string json) {
        var d = JsonUtility.FromJson<Datos>(json);
    }
}

[System.Serializable] public class Datos { public int nivel; public int oro; }
EOT;

$code_unity_tpl = <<<'EOT'
// En la plantilla WebGL, guardar la instancia para que el plugin la encuentre:
createUnityInstance(canvas, config).then((instance) => { window.unityInstance = instance; });
EOT;

$code_zip = <<<'EOT'
mi-juego.zip
├── index.html        <- obligatorio, en minúsculas, en la raíz
├── js/
│   └── juego.js
├── css/
│   └── estilos.css
└── img/
    └── personaje.png
EOT;

function bloque_codigo(string $c): void
{
  echo '<pre class="bg-black rounded-3 p-3 small mb-0 gh-pre-scroll"><code>' .
    e($c) .
    "</code></pre>";
}

include __DIR__ . "/includes/header.php";
?>

<div class="container py-4 gh-contenedor-lg">
  <div class="mb-4">
    <h1 class="h2 text-info mb-1">📖 Documentación de GameHub</h1>
    <p class="text-secondary mb-0">Todo lo que necesitas para publicar tu juego: requisitos, motores soportados,
      guardado de progreso y revisión.</p>
  </div>

  <div class="row g-4">
    <!-- Índice -->
    <aside class="col-lg-3 d-none d-lg-block">
      <nav id="toc" class="list-group sticky-top gh-sticky-1">
        <a class="list-group-item list-group-item-action" href="#pasos">Cómo publicar</a>
        <a class="list-group-item list-group-item-action" href="#requisitos">Requisitos del ZIP</a>
        <a class="list-group-item list-group-item-action" href="#motores">Motores soportados</a>
        <a class="list-group-item list-group-item-action" href="#sdk">SDK: progreso y puntajes</a>
        <a class="list-group-item list-group-item-action" href="#moderacion">Revisión de juegos</a>
        <a class="list-group-item list-group-item-action" href="#api">API REST</a>
        <a class="list-group-item list-group-item-action" href="#concurrencia">Concurrencia</a>
        <a class="list-group-item list-group-item-action" href="#faq">Errores frecuentes</a>
      </nav>
    </aside>

    <main class="col-lg-9">

      <!-- Pasos -->
      <section id="pasos" class="mb-5 gh-scroll-margen">
        <h2 class="h4 text-info">Cómo publicar un juego</h2>
        <div class="card border-0">
          <div class="card-body">
            <ol class="mb-0">
              <li class="mb-2"><strong>Crea una cuenta</strong> o inicia sesión. Los visitantes pueden jugar sin
                registrarse, pero solo los usuarios registrados pueden publicar.</li>
              <li class="mb-2"><strong>Prepara tu juego</strong> exportado para Web y comprímelo en un
                <code>.zip</code> que cumpla los <a href="#requisitos">requisitos</a>.
              </li>
              <li class="mb-2">Entra a <a href="agregar-juego.php">Agregar Juego</a>, completa título, descripción,
                motor y categorías (puedes elegir hasta 4: género y dispositivo PC o Móvil), y sube el ZIP (y una
                portada opcional).</li>
              <li class="mb-2">Tu juego queda en estado <span class="badge text-bg-warning">Pendiente</span> hasta que
                un administrador lo revise.</li>
              <li>Si se aprueba, aparece en la página principal para todos. Puedes ver su estado en tu <a
                  href="perfil.php">perfil</a>.</li>
            </ol>
          </div>
        </div>
      </section>

      <!-- Requisitos -->
      <section id="requisitos" class="mb-5 gh-scroll-margen">
        <h2 class="h4 text-info">Requisitos del ZIP</h2>

        <div class="card border-0 mb-3">
          <div class="card-body">
            <h3 class="h6">Estructura</h3>
            <p class="text-secondary">El archivo <code>index.html</code> debe estar en la raíz del ZIP (o dentro de
              <em>una única</em> carpeta que contenga todo el juego).
            </p>
            <?php bloque_codigo($code_zip); ?>
            <p class="text-secondary small mt-3 mb-0">Comprime el <strong>contenido</strong> de la carpeta del juego,
              no una carpeta dentro de otra. Si abres el ZIP y ves <code>index.html</code> directamente, está bien.
            </p>
          </div>
        </div>

        <div class="card border-0 mb-3">
          <div class="card-body">
            <h3 class="h6">Límites</h3>
            <div class="table-responsive">
              <table class="table small mb-0 gh-tabla-transparente">
                <tbody>
                  <tr>
                    <td>Tamaño del ZIP</td>
                    <td class="text-end fw-medium">
                      <?= e(subida_formato_bytes(SUBIDA_MAX_ZIP)) ?>
                    </td>
                  </tr>
                  <tr>
                    <td>Tamaño descomprimido</td>
                    <td class="text-end fw-medium">
                      <?= e(subida_formato_bytes(SUBIDA_MAX_DESCOMP)) ?>
                    </td>
                  </tr>
                  <tr>
                    <td>Cantidad de archivos</td>
                    <td class="text-end fw-medium">
                      <?= SUBIDA_MAX_ARCHIVOS ?>
                    </td>
                  </tr>
                  <tr>
                    <td>Portada (JPG, PNG, GIF o WEBP)</td>
                    <td class="text-end fw-medium">
                      <?= e(subida_formato_bytes(SUBIDA_MAX_PORTADA)) ?> · hasta 4000 × 4000 px
                    </td>
                  </tr>
                  <tr>
                    <td>Juegos pendientes por usuario</td>
                    <td class="text-end fw-medium">
                      <?= SUBIDA_MAX_PENDIENTES ?>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p class="text-secondary small mt-2 mb-0">El límite real puede ser menor si el servidor restringe las
              subidas; el formulario siempre muestra el máximo vigente.</p>
          </div>
        </div>

        <div class="card border-0 mb-3">
          <div class="card-body">
            <h3 class="h6">Archivos permitidos</h3>
            <?php foreach ($grupos as $nombre => $exts): ?>
            <div class="mb-2">
              <span class="text-secondary small">
                <?= e($nombre) ?>
              </span><br>
              <?php foreach ($exts as $x): ?>
              <span class="badge text-bg-secondary me-1">.
                <?= e($x) ?>
              </span>
              <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
            <p class="text-secondary small mt-3 mb-0">Se recomienda que todo el juego sea autocontenido: sin librerías
              ni fuentes cargadas desde internet, y con rutas relativas.</p>
          </div>
        </div>

        <div class="card border-0">
          <div class="card-body">
            <h3 class="h6">Archivos prohibidos</h3>
            <p class="text-secondary">Si el ZIP contiene cualquiera de estos, se rechaza completo:</p>
            <div class="mb-3">
              <?php foreach (SUBIDA_EXT_PELIGROSAS as $x): ?>
              <span class="badge text-bg-danger me-1">.
                <?= e($x) ?>
              </span>
              <?php endforeach; ?>
            </div>
            <ul class="text-secondary mb-0">
              <li>Nombres con una extensión prohibida en cualquier parte (por ejemplo <code>imagen.php.png</code>).
              </li>
              <li>Archivos ocultos o de configuración (los que empiezan con punto, como <code>.htaccess</code>).</li>
              <li>Rutas absolutas o con <code>..</code>, y enlaces simbólicos.</li>
              <li>Archivos sin extensión o con una extensión que no está en la lista permitida (por ejemplo los
                <code>.import</code> de Godot).
              </li>
            </ul>
          </div>
        </div>
      </section>

      <!-- Motores -->
      <section id="motores" class="mb-5 gh-scroll-margen">
        <h2 class="h4 text-info">Motores soportados</h2>
        <div class="row row-cols-1 row-cols-md-3 g-3">
          <div class="col">
            <div class="card border-0 h-100">
              <div class="card-body">
                <h3 class="h6 text-info">HTML5</h3>
                <ul class="small text-secondary mb-0 ps-3">
                  <li>HTML, CSS y JavaScript (Canvas, SVG, Web Audio).</li>
                  <li>Sin frameworks que dependan de internet.</li>
                  <li>Pon tus scripts al final del <code>&lt;body&gt;</code>.</li>
                </ul>
              </div>
            </div>
          </div>
          <div class="col">
            <div class="card border-0 h-100">
              <div class="card-body">
                <h3 class="h6 text-info">Godot Web (4.x)</h3>
                <ul class="small text-secondary mb-0 ps-3">
                  <li>Renderer <em>Compatibility</em>.</li>
                  <li>Exporta con el nombre <code>index.html</code>.</li>
                  <li>Desactiva <em>Thread Support</em> y <em>Progressive Web App</em>.</li>
                  <li>Sube los archivos exportados, <strong>sin los <code>.import</code></strong>.</li>
                </ul>
              </div>
            </div>
          </div>
          <div class="col">
            <div class="card border-0 h-100">
              <div class="card-body">
                <h3 class="h6 text-info">Unity WebGL</h3>
                <ul class="small text-secondary mb-0 ps-3">
                  <li>Exporta con <em>Compression Format: Disabled</em> (o <em>Decompression Fallback</em>).</li>
                  <li>Sube el contenido de la carpeta de la compilación (<code>index.html</code>, <code>Build/</code>,
                    <code>TemplateData/</code>).
                  </li>
                </ul>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- SDK -->
      <section id="sdk" class="mb-5 gh-scroll-margen">
        <h2 class="h4 text-info">SDK: progreso y puntajes</h2>
        <p class="text-secondary">Usar el SDK es <strong>opcional</strong>: tu juego se puede publicar sin él. Si lo
          usas, GameHub guarda el avance de cada jugador (también de los invitados) y mantiene un ranking por juego.
        </p>

        <div class="card border-0 mb-3">
          <div class="card-body">
            <h3 class="h6">Cómo se carga</h3>
            <p class="text-secondary mb-2">Al subir el ZIP, GameHub inserta automáticamente en tu
              <code>index.html</code>:
            </p>
            <pre class="bg-black rounded-3 p-3 small mb-2"><code>&lt;script
                src="../../js/gamehub-sdk.js"&gt;&lt;/script&gt;</code></pre>
            <p class="text-secondary small mb-0">No hace falta que lo escribas. Como se inserta en el
              <code>&lt;head&gt;</code>, asegúrate de que tu código se ejecute al final del <code>&lt;body&gt;</code>
              o al cargar la página, para que <code>window.GameHub</code> ya exista. Tu juego debe seguir funcionando
              si <code>GameHub</code> no existe (por ejemplo, al probarlo en tu equipo).
            </p>
          </div>
        </div>

        <div class="card border-0 mb-3">
          <div class="card-body">
            <h3 class="h6">Funciones (todas devuelven promesas)</h3>
            <div class="table-responsive">
              <table class="table small align-middle mb-0 gh-tabla-transparente">
                <thead>
                  <tr>
                    <th>Función</th>
                    <th>Qué hace</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td><code>GameHub.cargarProgreso()</code></td>
                    <td>Devuelve el objeto guardado, o <code>null</code> si no hay progreso.</td>
                  </tr>
                  <tr>
                    <td><code>GameHub.guardarProgreso(objeto)</code></td>
                    <td>Guarda un objeto o arreglo JSON (máximo 64 KB).</td>
                  </tr>
                  <tr>
                    <td><code>GameHub.guardarPuntaje(n)</code></td>
                    <td>Registra un puntaje entero de 0 a 2147483647. Devuelve <code>{ ok, origen, mejor, esRecord
                        }</code>.</td>
                  </tr>
                  <tr>
                    <td><code>GameHub.obtenerRanking()</code></td>
                    <td>Devuelve <code>{ ranking: [{posicion, jugador, puntaje, tu}], mejor, origen }</code> (top 10).
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card border-0 mb-3">
          <div class="card-body">
            <h3 class="h6">Buenas prácticas</h3>
            <ul class="text-secondary mb-0">
              <li>Al iniciar, carga el progreso; si es <code>null</code>, empieza una partida nueva.</li>
              <li>Guarda solo en momentos importantes (subir de nivel, conseguir un objeto, pausar). <strong>Nunca en
                  cada frame</strong>; deja al menos 1 segundo entre guardados.</li>
              <li>Guarda el puntaje al terminar cada partida.</li>
              <li>Guarda datos de avance (nivel, vidas, monedas, ajustes), no el estado de cada frame.</li>
              <li>Si GameHub no responde (sin conexión), el SDK guarda en el navegador y sincroniza cuando vuelve la
                conexión.</li>
              <li>El servidor siempre identifica al jugador por su sesión o cookie; no es necesario (ni posible)
                enviar un id de jugador.</li>
              <li>El progreso y el ranking solo funcionan con juegos <strong>aprobados</strong>; mientras está
                pendiente, tu juego usa el modo local.</li>
            </ul>
          </div>
        </div>

        <div class="card border-0">
          <div class="card-body">
            <h3 class="h6 mb-3">Ejemplos por motor</h3>
            <ul class="nav nav-tabs mb-3" role="tablist">
              <li class="nav-item" role="presentation"><button class="nav-link active" data-bs-toggle="tab"
                  data-bs-target="#tab-html" type="button" role="tab">HTML5</button></li>
              <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab"
                  data-bs-target="#tab-godot" type="button" role="tab">Godot</button></li>
              <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab"
                  data-bs-target="#tab-unity" type="button" role="tab">Unity</button></li>
            </ul>
            <div class="tab-content">
              <div class="tab-pane fade show active" id="tab-html" role="tabpanel">
                <?php bloque_codigo($code_html); ?>
              </div>
              <div class="tab-pane fade" id="tab-godot" role="tabpanel">
                <p class="text-secondary small">Godot habla con JavaScript mediante <code>JavaScriptBridge</code>.
                  Guarda este archivo como <code>gamehub.gd</code>, regístralo como autoload <code>GameHubSDK</code> y
                  úsalo como en el segundo bloque. Fuera del navegador (en el editor) guarda en <code>user://</code>
                  para que puedas probar.</p>
                <p class="small fw-medium mb-1">gamehub.gd</p>
                <?php bloque_codigo($code_godot); ?>
                <p class="small fw-medium mt-3 mb-1">Uso en tu juego</p>
                <?php bloque_codigo($code_godot_uso); ?>
              </div>
              <div class="tab-pane fade" id="tab-unity" role="tabpanel">
                <p class="text-secondary small">Unity usa un plugin <code>.jslib</code> para llamar a JavaScript y
                  <code>SendMessage</code> para devolver los datos. El progreso se intercambia como texto JSON.
                </p>
                <p class="small fw-medium mb-1">1. Plugin (jslib)</p>
                <?php bloque_codigo($code_unity_jslib); ?>
                <p class="small fw-medium mt-3 mb-1">2. Plantilla WebGL</p>
                <?php bloque_codigo($code_unity_tpl); ?>
                <p class="small fw-medium mt-3 mb-1">3. Script de C#</p>
                <?php bloque_codigo($code_unity_cs); ?>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Moderación -->
      <section id="moderacion" class="mb-5 gh-scroll-margen">
        <h2 class="h4 text-info">Revisión de juegos</h2>
        <div class="card border-0">
          <div class="card-body">
            <p class="text-secondary">Todo juego pasa por una revisión manual antes de publicarse.</p>
            <div class="table-responsive mb-3">
              <table class="table small align-middle mb-0 gh-tabla-transparente">
                <thead>
                  <tr>
                    <th>Estado</th>
                    <th>Significado</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td><span class="badge text-bg-warning">Pendiente</span></td>
                    <td>Recibido; espera la revisión de un administrador. Aún no es visible para los demás.</td>
                  </tr>
                  <tr>
                    <td><span class="badge text-bg-success">Aprobado</span></td>
                    <td>Publicado en la página principal. El guardado de progreso y el ranking quedan activos.</td>
                  </tr>
                  <tr>
                    <td><span class="badge text-bg-danger">Rechazado</span></td>
                    <td>No se publicó. El administrador deja observaciones con el motivo.</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p class="text-secondary mb-1">Los administradores comprueban que el juego:</p>
            <ul class="text-secondary mb-0">
              <li>Carga y se puede jugar correctamente.</li>
              <li>Coincide con el título, la descripción y el motor indicados.</li>
              <li>No contiene contenido ofensivo, malicioso ni que infrinja derechos de autor.</li>
            </ul>
          </div>
        </div>
      </section>

      <!-- API REST -->
      <section id="api" class="mb-5 gh-scroll-margen">
        <h2 class="h4 text-info">API REST</h2>
        <div class="card border-0">
          <div class="card-body">
            <p class="text-secondary">Todas las respuestas son JSON (<code>{"ok":true|false,"mensaje":"..."}</code>).
              Las rutas aceptan <code>/api/juegos.php/5</code> y, si tu servidor permite <code>.htaccess</code>,
              también <code>/api/juegos/5</code>.</p>

            <h3 class="h6 text-info">Autenticación y permisos</h3>
            <ul class="text-secondary">
              <li>La sesión viaja en una cookie <code>HttpOnly</code>, <code>SameSite=Lax</code> y <code>Secure</code>
                cuando el sitio usa HTTPS. Dura 30 días y se renueva con cada visita.</li>
              <li>Sin sesión en un endpoint privado: <span class="badge text-bg-danger">401</span>. Con sesión pero
                sin el rol necesario: <span class="badge text-bg-danger">403</span>. Una cuenta bloqueada pierde la
                sesión al instante (401).</li>
              <li><strong>Regla CSRF única:</strong> toda escritura (POST, PATCH, DELETE) hecha con sesión debe enviar
                la cabecera <code>X-CSRF-Token</code> (se obtiene en <code>login</code> o <code>me</code>). Excepción:
                <code>progreso.php</code> y <code>puntuacion.php</code>, que usa el SDK de los juegos, exigen
                <code>Content-Type: application/json</code> (los navegadores bloquean que otro sitio lo envíe) y el
                servidor decide siempre quién es el jugador.
              </li>
            </ul>

            <h3 class="h6 text-info">Endpoints</h3>
            <div class="table-responsive mb-3">
              <table class="table small align-middle mb-0 gh-tabla-transparente">
                <thead>
                  <tr>
                    <th>Método y ruta</th>
                    <th>Quién</th>
                    <th>Qué hace</th>
                    <th>Códigos</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td><code>POST /api/auth.php/login</code></td>
                    <td>Público</td>
                    <td>Inicia sesión: <code>{"correo","contrasena"}</code></td>
                    <td>200, 400, 401, 403 (bloqueada)</td>
                  </tr>
                  <tr>
                    <td><code>GET /api/auth.php/me</code></td>
                    <td>Con sesión</td>
                    <td>Usuario actual y token CSRF</td>
                    <td>200, 401</td>
                  </tr>
                  <tr>
                    <td><code>POST /api/auth.php/logout</code></td>
                    <td>Con sesión</td>
                    <td>Cierra la sesión</td>
                    <td>204, 401, 403</td>
                  </tr>
                  <tr>
                    <td><code>GET /api/juegos.php</code></td>
                    <td>Público</td>
                    <td>Catálogo: <code>?cat=&amp;q=&amp;pagina=</code> (<code>cat</code> puede ser un género o PC /
                      Móvil). Con sesión: <code>?mios=1</code>; admin/creador: <code>?estado=</code></td>
                    <td>200, 400, 401, 403</td>
                  </tr>
                  <tr>
                    <td><code>GET /api/juegos.php/{id}</code></td>
                    <td>Público / dueño / admin</td>
                    <td>Detalle. Un juego pendiente o rechazado solo lo ven su dueño y los administradores</td>
                    <td>200, 404</td>
                  </tr>
                  <tr>
                    <td><code>POST /api/juegos.php</code></td>
                    <td>Jugador, creador</td>
                    <td>Publica un juego (multipart con ZIP, ver arriba)</td>
                    <td>201, 401, 403, 409 (límite de pendientes), 413, 422</td>
                  </tr>
                  <tr>
                    <td><code>PATCH /api/juegos.php/{id}</code></td>
                    <td>Dueño, admin, creador</td>
                    <td>Edita <code>titulo</code>, <code>descripcion</code>, <code>categorias</code> (arreglo, de 1 a
                      4)</td>
                    <td>200, 401, 403, 404, 422</td>
                  </tr>
                  <tr>
                    <td><code>PATCH /api/juegos.php/{id}</code></td>
                    <td>Admin</td>
                    <td>Revisa: <code>{"estado":"aprobado"|"rechazado","observaciones"}</code></td>
                    <td>200, 400, 403, 404, 409 (ya revisado)</td>
                  </tr>
                  <tr>
                    <td><code>DELETE /api/juegos.php/{id}</code></td>
                    <td>Dueño, admin, creador</td>
                    <td>Baja lógica (no borra filas ni archivos)</td>
                    <td>204, 401, 403, 404, 409 (ya estaba de baja)</td>
                  </tr>
                  <tr>
                    <td><code>PATCH /api/perfil.php</code></td>
                    <td>Con sesión</td>
                    <td>Cambia tu nombre de usuario: <code>{"nombre_usuario":"nuevo"}</code></td>
                    <td>200, 401, 403, 409 (en uso), 422</td>
                  </tr>
                  <tr>
                    <td><code>GET /api/favoritos.php</code></td>
                    <td>Con sesión</td>
                    <td>Tus favoritos</td>
                    <td>200, 401</td>
                  </tr>
                  <tr>
                    <td><code>POST /api/favoritos.php</code></td>
                    <td>Con sesión</td>
                    <td><code>{"id_juego":3}</code> agrega a favoritos</td>
                    <td>201, 400, 401, 403, 404, 409 (ya estaba)</td>
                  </tr>
                  <tr>
                    <td><code>DELETE /api/favoritos.php/{id}</code></td>
                    <td>Con sesión</td>
                    <td>Quita un favorito propio</td>
                    <td>204, 401, 403, 404</td>
                  </tr>
                  <tr>
                    <td><code>GET /api/usuarios.php</code></td>
                    <td>Admin, creador</td>
                    <td>Cuentas: <code>?q=&amp;rol=&amp;estado=&amp;pagina=</code></td>
                    <td>200, 401, 403</td>
                  </tr>
                  <tr>
                    <td><code>PATCH /api/usuarios.php/{id}</code></td>
                    <td>Admin, creador</td>
                    <td>Bloquea o desbloquea: <code>{"bloqueado":true,"motivo":"..."}</code>. El creador bloquea a
                      admins y jugadores; el admin solo a jugadores; nadie a sí mismo</td>
                    <td>200, 400, 401, 403, 404, 409</td>
                  </tr>
                  <tr>
                    <td><code>GET /api/reportes.php/juegos</code></td>
                    <td>Admin, creador</td>
                    <td>Partidas, jugadores, mejor puntaje, promedio y favoritos por juego. Filtros: <code>estado,
                        motor, categoria, desde, hasta, bajas</code></td>
                    <td>200, 400, 401, 403</td>
                  </tr>
                  <tr>
                    <td><code>GET|POST /api/progreso.php</code></td>
                    <td>Jugador o invitado (SDK)</td>
                    <td>Lee o guarda el progreso del juego</td>
                    <td>200, 400, 404, 413, 415</td>
                  </tr>
                  <tr>
                    <td><code>GET|POST /api/puntuacion.php</code></td>
                    <td>Jugador o invitado (SDK)</td>
                    <td>Ranking top 10 / registra un puntaje</td>
                    <td>200, 201, 400, 404, 415</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <h3 class="h6 text-info">Ejemplos</h3>
            <?php bloque_codigo(
  <<<'TXT'
POST /api/auth.php/login
Content-Type: application/json

{"correo":"ana@ejemplo.com","contrasena":"Demo12345"}

200 → {"ok":true,"usuario":{"id_usuario":3,"nombre_usuario":"ana","rol":"jugador"},"csrf":"9f2c..."}
401 → {"ok":false,"mensaje":"Correo o contraseña incorrectos."}
403 → {"ok":false,"mensaje":"Tu cuenta está bloqueada. Motivo: ..."}

PATCH /api/usuarios.php/7
X-CSRF-Token: 9f2c...
Content-Type: application/json

{"bloqueado":true,"motivo":"Subió contenido ofensivo"}

200 → {"ok":true,"mensaje":"Cuenta bloqueada.","id_usuario":7,"bloqueado":true}
409 → {"ok":false,"mensaje":"La cuenta ya estaba bloqueada."}

Error de validación (422 o 400):
{"ok":false,"mensaje":"Revisa los campos.","errores":{"titulo":"Entre 3 y 100 caracteres."}}
TXT
); ?>
          </div>
        </div>
      </section>

      <!-- Concurrencia -->
      <section id="concurrencia" class="mb-5 gh-scroll-margen">
        <h2 class="h4 text-info">Concurrencia y reglas de negocio</h2>
        <div class="card border-0">
          <div class="card-body">
            <p class="text-secondary">Qué pasa cuando dos personas actúan al mismo tiempo sobre lo mismo y cómo se
              resuelve:</p>
            <div class="table-responsive">
              <table class="table small align-middle mb-0 gh-tabla-transparente">
                <thead>
                  <tr>
                    <th>Situación</th>
                    <th>Cómo se evita el conflicto</th>
                    <th>Respuesta</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td>Dos administradores aprueban/rechazan el mismo juego</td>
                    <td><code>UPDATE ... WHERE estado = 'pendiente'</code> dentro de una transacción: solo uno cambia
                      la fila</td>
                    <td>El segundo recibe <span class="badge text-bg-danger">409</span></td>
                  </tr>
                  <tr>
                    <td>Dos clics seguidos en la estrella de favoritos (o dos pestañas)</td>
                    <td>Llave <code>UNIQUE (id_jugador, id_juego)</code></td>
                    <td>Un solo registro; el segundo recibe 409 y la interfaz solo sincroniza la estrella</td>
                  </tr>
                  <tr>
                    <td>Dos bloqueos simultáneos de la misma cuenta</td>
                    <td><code>UPDATE ... WHERE bloqueado = 0</code> dentro de una transacción</td>
                    <td>El segundo recibe 409</td>
                  </tr>
                  <tr>
                    <td>Dos guardados de progreso a la vez</td>
                    <td>Transacción con <code>SELECT ... FOR UPDATE</code> y llave única por jugador y juego</td>
                    <td>Gana el último; nunca se duplica la fila</td>
                  </tr>
                  <tr>
                    <td>Dos registros con el mismo correo o usuario</td>
                    <td>Llaves <code>UNIQUE</code>; el error de llave duplicada se muestra junto al campo</td>
                    <td>Uno se registra, el otro ve el mensaje</td>
                  </tr>
                  <tr>
                    <td>Un jugador sube varios ZIP a la vez (límite de 5 pendientes)</td>
                    <td>Se cuenta dentro de la transacción de alta; en caso extremo el límite puede excederse en un
                      juego, lo que no afecta la integridad</td>
                    <td>409 al llegar al límite</td>
                  </tr>
                  <tr>
                    <td>Juego dado de baja con puntajes y favoritos</td>
                    <td>Baja lógica (<code>activo = 0</code>): no se borra nada, así las claves foráneas con <code>ON
                        DELETE CASCADE</code> no eliminan historial</td>
                    <td>204</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- FAQ -->
      <section id="faq" class="mb-4 gh-scroll-margen">
        <h2 class="h4 text-info">Errores frecuentes</h2>
        <div class="accordion" id="faqAcc">
          <?php
          $faq = [
            [
              "«No se encontró index.html en la raíz del ZIP»",
              "El archivo debe llamarse exactamente <code>index.html</code> (en minúsculas) y estar en la raíz, o dentro de una única carpeta que lo contenga todo. Probablemente comprimiste una carpeta dentro de otra, o el archivo se llama distinto.",
            ],
            [
              "«Tipo de archivo no permitido: …»",
              "El ZIP trae un archivo cuya extensión no está en la lista de permitidas. Es común con los archivos <code>.import</code> que Godot crea al exportar dentro de la carpeta del proyecto: bórralos antes de comprimir.",
            ],
            [
              "«Archivo no permitido por seguridad: …»",
              "Contiene una extensión prohibida (<code>.php</code>, <code>.exe</code>, <code>.sh</code>…), incluso dentro de un nombre como <code>imagen.php.png</code>. Elimina ese archivo del ZIP.",
            ],
            [
              "«El ZIP contiene archivos ocultos o de configuración»",
              "Hay archivos que empiezan con punto (<code>.htaccess</code>, <code>.git</code>…). Elimínalos antes de comprimir. Los archivos <code>.DS_Store</code> y <code>__MACOSX</code> de macOS se ignoran sin problema.",
            ],
            [
              "El archivo supera el tamaño máximo",
              'Revisa los <a href="#requisitos">límites</a>. Si el formulario muestra un máximo menor a lo esperado, el servidor limita las subidas; el administrador puede ampliarlo.',
            ],
            [
              "«Ya tienes N juegos pendientes de revisión»",
              "Hay un máximo de juegos en espera por usuario. Espera a que se revisen los que ya enviaste.",
            ],
            [
              "Mi juego se queda en la pantalla de carga",
              "Abre la consola del navegador (F12) y busca errores. En Godot, verifica que exportaste sin <em>Thread Support</em>. En Unity, exporta sin compresión.",
            ],
            [
              "El progreso no se guarda",
              "Mientras el juego está pendiente, el guardado funciona solo en el navegador (modo local). Al aprobarse pasa a guardarse en GameHub. Comprueba también que tu código use <code>GameHub</code> después de que la página cargó.",
            ],
          ];
          foreach ($faq as $i => [$p, $r]): ?>
          <div class="accordion-item border-0 mb-2 rounded-3 overflow-hidden">
            <h3 class="accordion-header">
              <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                data-bs-target="#faq<?= $i ?>">
                <?= e($p) ?>
              </button>
            </h3>
            <div id="faq<?= $i ?>" class="accordion-collapse collapse" data-bs-parent="#faqAcc">
              <div class="accordion-body text-secondary small">
                <?= $r ?>
              </div>
            </div>
          </div>
          <?php endforeach;
          ?>
        </div>
      </section>

      <div class="text-center mt-5">
        <a class="btn btn-info" href="agregar-juego.php">+ Agregar Juego</a>
      </div>
    </main>
  </div>
</div>

<?php $scripts = ["js/docs.js"];
include __DIR__ . "/includes/footer.php"; ?>
