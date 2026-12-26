document.addEventListener('DOMContentLoaded', () => {
  const navToggle = document.getElementById('nav-toggle');
  const navigation = document.getElementById('main-navigation');

  if (navToggle && navigation) {
    const closeNavigation = () => {
      navigation.classList.remove('open');
      navToggle.setAttribute('aria-expanded', 'false');
    };
    navToggle.addEventListener('click', () => {
      const open = navigation.classList.toggle('open');
      navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    navigation.querySelectorAll('a').forEach((link) => link.addEventListener('click', closeNavigation));
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        closeNavigation();
        navToggle.focus();
      }
    });
    document.addEventListener('click', (event) => {
      if (!navigation.contains(event.target) && !navToggle.contains(event.target)) closeNavigation();
    });
  }

  const socialRows = document.getElementById('social-rows');
  const addSocialRow = document.getElementById('add-social-row');
  const socialTemplate = document.getElementById('social-row-template');
  if (socialRows && addSocialRow && socialTemplate) {
    addSocialRow.addEventListener('click', () => {
      const row = socialTemplate.content.firstElementChild.cloneNode(true);
      socialRows.appendChild(row);
      row.querySelector('input')?.focus();
    });
  }

  document.addEventListener('click', (event) => {
    const removeButton = event.target.closest('.remove-social-row');
    if (removeButton) {
      removeButton.closest('.social-row')?.remove();
      return;
    }
    const confirmElement = event.target.closest('[data-confirm]:not(form)');
    if (confirmElement && !window.confirm(confirmElement.dataset.confirm)) {
      event.preventDefault();
      event.stopPropagation();
    }
  });

  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });
});
