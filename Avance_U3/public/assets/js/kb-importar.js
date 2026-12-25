/*
 * Filtra las categorías de la base de conocimiento según el servicio seleccionado.
 * Se carga como archivo externo para cumplir la CSP (script-src 'self') tanto en
 * la importación de manuales como en la vista previa de confirmación.
 */
(function () {
    const servicio = document.getElementById('id_servicio');
    const categoria = document.getElementById('id_categoria');

    if (!servicio || !categoria) {
        return;
    }

    const opciones = Array.from(categoria.querySelectorAll('option[data-service]'));

    function filtrar() {
        const seleccionado = servicio.value;

        opciones.forEach(function (opcion) {
            const visible = seleccionado === '' || opcion.dataset.service === seleccionado;
            opcion.hidden = !visible;
            opcion.disabled = !visible;
        });

        if (categoria.selectedOptions.length === 0 || categoria.selectedOptions[0].disabled) {
            categoria.value = '';
        }
    }

    servicio.addEventListener('change', filtrar);
    filtrar();
})();
