/* Documentación (docs.php): resalta en el índice la sección que se está leyendo. */
window.addEventListener("load", function () {
  if (window.bootstrap)
    new bootstrap.ScrollSpy(document.body, {
      target: "#toc",
      rootMargin: "0px 0px -60%",
    });
});
