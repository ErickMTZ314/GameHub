/* Estrella de favoritos del catálogo (index.php). Usa POST / DELETE /api/favoritos.php. */
(function () {
  "use strict";

  function pintar(btn, activo) {
    btn.classList.toggle("activo", activo);
    btn.setAttribute("aria-pressed", activo ? "true" : "false");
    btn.textContent = activo ? "★" : "☆";
    var etq = activo ? "Quitar de favoritos" : "Agregar a favoritos";
    btn.title = etq;
    btn.setAttribute("aria-label", etq + ": " + (btn.dataset.titulo || ""));
  }

  document.addEventListener("click", async function (ev) {
    var btn = ev.target.closest(".gh-fav");
    if (!btn) return;
    if (!GH.logueado) {
      window.location.href = "login.php";
      return;
    } // los invitados deben iniciar sesión
    if (btn.disabled) return;

    var id = parseInt(btn.dataset.idJuego, 10);
    var estabaActivo = btn.classList.contains("activo");
    btn.disabled = true;

    var r = estabaActivo
      ? await GH.api("DELETE", "api/favoritos.php/" + id)
      : await GH.api("POST", "api/favoritos.php", { id_juego: id });

    btn.disabled = false;
    if (r.ok) {
      pintar(btn, !estabaActivo);
      GH.aviso(
        estabaActivo ? "Quitado de favoritos." : "Agregado a favoritos.",
        "success",
      );
    } else if (r.status === 409) {
      // ya estaba (otra pestaña): solo sincronizamos la estrella
      pintar(btn, true);
    } else if (r.status === 404 && estabaActivo) {
      pintar(btn, false);
    } else {
      GH.aviso(r.datos.mensaje || "No se pudo actualizar tus favoritos.","danger",);
    }
  });
})();
