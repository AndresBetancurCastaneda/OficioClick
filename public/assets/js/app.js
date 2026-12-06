document.addEventListener('DOMContentLoaded', function () {
  // Conecta el menú móvil solo cuando existen ambos controles en la página.
  const navToggle = document.querySelector('.nav-toggle');
  const mainNav = document.querySelector('.main-nav');

  if (navToggle && mainNav) {
    // Cierra el menú y mantiene sincronizado su estado accesible.
    function closeNavigation() {
      navToggle.setAttribute('aria-expanded', 'false');
      navToggle.setAttribute('aria-label', 'Abrir menú de navegación');
      mainNav.classList.remove('is-open');
    }

    navToggle.setAttribute('aria-label', 'Abrir menú de navegación');
    // Alterna la navegación y anuncia el estado actual al lector de pantalla.
    navToggle.addEventListener('click', function () {
      const isExpanded = navToggle.getAttribute('aria-expanded') === 'true';
      navToggle.setAttribute('aria-expanded', String(!isExpanded));
      navToggle.setAttribute(
        'aria-label',
        isExpanded ? 'Abrir menú de navegación' : 'Cerrar menú de navegación'
      );
      mainNav.classList.toggle('is-open', !isExpanded);
    });

    // Cierra el menú después de elegir un enlace.
    mainNav.addEventListener('click', function (event) {
      if (event.target instanceof Element && event.target.closest('a')) {
        closeNavigation();
      }
    });

    // Permite cerrar el menú con Escape y devuelve el foco al botón.
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && navToggle.getAttribute('aria-expanded') === 'true') {
        closeNavigation();
        navToggle.focus();
      }
    });

    // Evita dejar la navegación móvil abierta al volver al diseño de escritorio.
    window.addEventListener('resize', function () {
      if (window.innerWidth > 900) {
        closeNavigation();
      }
    });
  }

  const forms = document.querySelectorAll('form');
  document.querySelectorAll('[data-numeric-only]').forEach(function (input) {
    input.addEventListener('invalid', function () {
      if (input.value !== '' && !/^[0-9]+$/.test(input.value)) {
        input.setCustomValidity('Solo se permiten números.');
      }
    });

    input.addEventListener('input', function () {
      input.value = input.value.replace(/[^0-9]/g, '');
      input.setCustomValidity('');
    });
  });

  // Respeta las confirmaciones opcionales y evita envíos repetidos mientras procesa.
  forms.forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        event.preventDefault();
        return;
      }

      const button = form.querySelector('button[type="submit"]');
      if (!button) return;
      const currentText = button.textContent.trim();
      button.disabled = true;
      button.dataset.originalText = currentText;
      button.textContent = 'Procesando...';
    });
  });
});
