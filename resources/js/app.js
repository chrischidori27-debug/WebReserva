import './bootstrap';

// Confirmaciones y estado de carga en formularios
document.addEventListener('submit', (evento) => {
    const formulario = evento.target;

    const mensaje = formulario.dataset.confirmar;
    if (mensaje && !window.confirm(mensaje)) {
        evento.preventDefault();
        return;
    }

    if (formulario.hasAttribute('data-formulario-compra')) {
        const boton = formulario.querySelector('button[type="submit"]');
        if (boton) {
            boton.disabled = true;
            boton.textContent = 'Procesando...';
        }
    }
});

// Selector de cantidad del detalle: actualiza la cantidad y el total mostrados (el total real lo calcula la base de datos).
document.querySelectorAll('[data-selector-entradas]').forEach((formulario) => {
    const entrada = formulario.querySelector('input[name="cantidad"]');
    const precio = parseFloat(formulario.dataset.precio || '0');
    const cantidadTexto = formulario.querySelector('[data-cantidad-texto]');
    const totalTexto = formulario.querySelector('[data-total-texto]');
    if (!entrada) return;

    const ajustar = () => {
        const maximo = parseInt(entrada.max || '10', 10);
        let valor = parseInt(entrada.value, 10);
        if (Number.isNaN(valor) || valor < 1) valor = 1;
        if (valor > maximo) valor = maximo;
        entrada.value = valor;
        if (cantidadTexto) cantidadTexto.textContent = valor;
        if (totalTexto) totalTexto.textContent = 'Bs ' + (precio * valor).toFixed(2);
    };

    formulario.querySelectorAll('[data-paso]').forEach((boton) => {
        boton.addEventListener('click', () => {
            entrada.value = (parseInt(entrada.value, 10) || 1) + parseInt(boton.dataset.paso, 10);
            ajustar();
        });
    });
    entrada.addEventListener('input', ajustar);
    ajustar();
});

// Galería del detalle: al elegir una miniatura se cambia la imagen principal.
document.querySelectorAll('[data-galeria-miniatura]').forEach((miniatura) => {
    miniatura.addEventListener('click', () => {
        const principal = document.querySelector('[data-galeria-principal]');
        if (!principal) return;
        principal.style.setProperty('--imagen', `url('${miniatura.dataset.imagen}')`);
        document.querySelectorAll('[data-galeria-miniatura]').forEach((m) => m.classList.remove('activa'));
        miniatura.classList.add('activa');
    });
});

// Ordenar el listado de eventos sin pulsar un botón.
document.querySelectorAll('[data-enviar-al-cambiar]').forEach((campo) => {
    campo.addEventListener('change', () => campo.form && campo.form.submit());
});

// Subida de fotografías: arrastrar y soltar, vista previa y quitar antes de enviar.
document.querySelectorAll('[data-dropzone]').forEach((zona) => {
    const entrada = zona.querySelector('[data-dropzone-input]');
    const previas = document.querySelector('[data-dropzone-previas]');
    if (!entrada || !previas) return;

    let archivos = [];
    const tiposValidos = ['image/jpeg', 'image/png'];

    const sincronizar = () => {
        const lista = new DataTransfer();
        archivos.forEach((archivo) => lista.items.add(archivo));
        entrada.files = lista.files;

        previas.innerHTML = '';
        archivos.forEach((archivo, indice) => {
            const figura = document.createElement('figure');
            figura.className = 'foto-previa';
            figura.style.backgroundImage = `url('${URL.createObjectURL(archivo)}')`;

            const quitar = document.createElement('button');
            quitar.type = 'button';
            quitar.className = 'foto-quitar';
            quitar.setAttribute('aria-label', 'Quitar fotografía');
            quitar.textContent = '×';
            quitar.addEventListener('click', () => {
                archivos.splice(indice, 1);
                sincronizar();
            });

            figura.appendChild(quitar);
            previas.appendChild(figura);
        });
    };

    const agregar = (nuevos) => {
        Array.from(nuevos)
            .filter((archivo) => tiposValidos.includes(archivo.type) && archivo.size <= 4 * 1024 * 1024)
            .forEach((archivo) => archivos.push(archivo));
        archivos = archivos.slice(0, 5);
        sincronizar();
    };

    entrada.addEventListener('change', () => agregar(entrada.files));

    ['dragenter', 'dragover'].forEach((tipo) => zona.addEventListener(tipo, (e) => {
        e.preventDefault();
        zona.classList.add('arrastrando');
    }));
    ['dragleave', 'drop'].forEach((tipo) => zona.addEventListener(tipo, (e) => {
        e.preventDefault();
        zona.classList.remove('arrastrando');
    }));
    zona.addEventListener('drop', (e) => agregar(e.dataTransfer.files));
});

// Teléfonos: solo números, espacios y el signo + (este último únicamente al inicio).
document.addEventListener('input', (evento) => {
    const campo = evento.target;
    if (!(campo instanceof HTMLInputElement) || !campo.hasAttribute('data-solo-telefono')) return;

    let valor = campo.value.replace(/[^0-9+ ]/g, '');
    valor = valor.charAt(0) === '+' ? '+' + valor.slice(1).replace(/\+/g, '') : valor.replace(/\+/g, '');
    if (valor !== campo.value) campo.value = valor;
});

// Eventos: el fin no puede ser anterior al inicio.
document.querySelectorAll('input[name="fecha_inicio"]').forEach((inicio) => {
    const fin = document.querySelector('input[name="fecha_fin"]');
    if (!fin) return;

    const sincronizar = () => { if (inicio.value) fin.min = inicio.value; };
    inicio.addEventListener('change', sincronizar);
    sincronizar();
});
