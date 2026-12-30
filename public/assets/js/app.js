function hessBuildEditorTable(rows, columns) {
  if (!Number.isInteger(rows) || rows < 2 || rows > 10 || !Number.isInteger(columns) || columns < 1 || columns > 6) {
    throw new RangeError('Bitte 2–10 Zeilen und 1–6 Spalten angeben.');
  }

  let html = '<table><thead><tr>';
  for (let column = 1; column <= columns; column++) {
    html += `<th>Spalte ${column}</th>`;
  }
  html += '</tr></thead><tbody>';
  for (let row = 2; row <= rows; row++) {
    html += '<tr>';
    for (let column = 1; column <= columns; column++) {
      html += '<td>Zelle</td>';
    }
    html += '</tr>';
  }
  html += '</tbody></table><p><br></p>';
  return html;
}

function hessWrapParticipationGuidelines(editor) {
  const selection = window.getSelection();
  if (!selection || selection.rangeCount === 0) return false;
  const range = selection.getRangeAt(0);
  if (!editor.contains(range.commonAncestorContainer)) return false;

  const element = range.startContainer.nodeType === 1
    ? range.startContainer
    : range.startContainer.parentElement;
  if (!element) return false;

  const existing = element.closest('.participation-guidelines');
  if (existing && existing !== editor && editor.contains(existing)) {
    const canUnwrap = existing.tagName === 'DIV'
      && existing.attributes.length === 1
      && existing.classList.length === 1;
    if (canUnwrap) {
      const parent = existing.parentNode;
      while (existing.firstChild) parent.insertBefore(existing.firstChild, existing);
      existing.remove();
    } else {
      existing.classList.remove('participation-guidelines');
    }
    const newRange = document.createRange();
    newRange.selectNodeContents(editor);
    newRange.collapse(false);
    selection.removeAllRanges();
    selection.addRange(newRange);
    return true;
  }

  const block = element.closest('p, h2, h3, h4, h5, blockquote, div, section, article');
  const target = block && block !== editor && editor.contains(block) ? block : null;
  const wrapper = document.createElement('div');
  wrapper.className = 'participation-guidelines';

  if (target) {
    target.parentNode.insertBefore(wrapper, target);
    wrapper.appendChild(target);
  } else {
    while (editor.firstChild) wrapper.appendChild(editor.firstChild);
    editor.appendChild(wrapper);
  }

  const newRange = document.createRange();
  newRange.selectNodeContents(wrapper);
  newRange.collapse(false);
  selection.removeAllRanges();
  selection.addRange(newRange);
  return true;
}

document.addEventListener('DOMContentLoaded', () => {
  const adminHeader = document.querySelector('.admin-header');
  const updateAdminHeaderOffset = () => {
    if (!adminHeader) return;
    document.documentElement.style.setProperty('--admin-header-offset', `${adminHeader.offsetHeight + 8}px`);
  };
  updateAdminHeaderOffset();
  window.addEventListener('resize', updateAdminHeaderOffset);
  window.addEventListener('load', updateAdminHeaderOffset);
  if (adminHeader && typeof window.ResizeObserver === 'function') {
    const headerObserver = new window.ResizeObserver(updateAdminHeaderOffset);
    headerObserver.observe(adminHeader);
  }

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

  const pageType = document.getElementById('page-type');
  const toggleEventFields = () => {
    if (!pageType) return;
    const isEvent = pageType.value === 'event';
    document.querySelectorAll('[data-event-only]').forEach((field) => {
      field.hidden = !isEvent;
      if (isEvent) field.removeAttribute('aria-hidden');
      else field.setAttribute('aria-hidden', 'true');
      field.querySelectorAll('input, select, textarea').forEach((input) => {
        input.disabled = !isEvent;
      });
    });
  };
  if (pageType) {
    pageType.addEventListener('change', toggleEventFields);
    toggleEventFields();
  }

  const syncRichText = (field) => {
    const source = field.querySelector('[data-rich-text-source]');
    const editor = field.querySelector('[data-rich-text-editor]');
    if (source && editor) source.value = editor.innerHTML;
  };

  document.querySelectorAll('[data-rich-text]').forEach((field) => {
    const source = field.querySelector('[data-rich-text-source]');
    const editor = field.querySelector('[data-rich-text-editor]');
    if (!source || !editor) return;

    const label = field.querySelector('label')?.textContent?.trim()
      || source.getAttribute('aria-label')
      || 'Text bearbeiten';
    editor.setAttribute('aria-label', label);
    editor.style.minHeight = `${Math.max(140, (Number(source.rows) || 6) * 24)}px`;

    const toolbar = document.createElement('div');
    toolbar.className = 'rich-text-toolbar';
    toolbar.setAttribute('role', 'toolbar');
    toolbar.setAttribute('aria-label', 'Textformatierung');
    const commands = [
      { label: 'Fett', command: 'bold', title: 'Fett' },
      { label: 'Kursiv', command: 'italic', title: 'Kursiv' },
      { label: 'Absatz', command: 'formatBlock', value: '<p>', title: 'Absatz' },
      { label: 'H2', command: 'formatBlock', value: '<h2>', title: 'Überschrift Ebene 2' },
      { label: 'H3', command: 'formatBlock', value: '<h3>', title: 'Überschrift Ebene 3' },
      { label: '• Liste', command: 'insertUnorderedList', title: 'Aufzählung' },
      { label: '1. Liste', command: 'insertOrderedList', title: 'Nummerierte Liste' },
      { label: 'Tabelle', command: 'insertTable', title: 'Einfache Tabelle einfügen (z. B. 2x2)' },
      { label: 'HG:orange', command: 'participationGuidelines', title: 'Teilnahmehinweise ein- oder ausrahmen' },
      { label: 'PDF-Ausschreibung', command: 'insertProspectusMarker', title: 'Marker ###AUSSCHREIBUNG### einfügen' },
      { label: 'Link', command: 'createLink', title: 'Link einfügen' },
      { label: 'Link lösen', command: 'unlink', title: 'Link entfernen' },
      { label: 'Format löschen', command: 'removeFormat', title: 'Formatierung entfernen' },
    ].filter((item) => (item.command !== 'participationGuidelines' || field.hasAttribute('data-editor-guidelines'))
      && (item.command !== 'insertProspectusMarker' || field.hasAttribute('data-editor-prospectus')));

    commands.forEach((item) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = item.label;
      button.title = item.title;
      button.setAttribute('aria-label', item.title);
      button.dataset.editorCommand = item.command;
      button.addEventListener('mousedown', (event) => event.preventDefault());
      button.addEventListener('click', () => {
        editor.focus();
        document.execCommand('styleWithCSS', false, false);
        if (item.command === 'insertProspectusMarker') {
          document.execCommand('insertText', false, '###AUSSCHREIBUNG###');
        } else if (item.command === 'participationGuidelines') {
          if (!hessWrapParticipationGuidelines(editor)) {
            window.alert('Bitte klicken Sie zuerst in den Textabsatz, den Sie einrahmen möchten.');
            return;
          }
        } else if (item.command === 'insertTable') {
          const input = window.prompt('Tabelle einfügen: Zeilen x Spalten (z. B. 2x2, maximal 10x6):', '2x2');
          if (input === null) return;
          const match = input.trim().match(/^(\d{1,2})\s*x\s*(\d{1,2})$/i);
          if (!match) {
            window.alert('Bitte das Format „Zeilen x Spalten“ verwenden, zum Beispiel 2x2 oder 3x3.');
            return;
          }
          try {
            const table = hessBuildEditorTable(Number(match[1]), Number(match[2]));
            document.execCommand('insertHTML', false, table);
          } catch (error) {
            window.alert(error instanceof RangeError ? error.message : 'Die Tabelle konnte nicht eingefügt werden.');
            return;
          }
        } else if (item.command === 'createLink') {
          const url = window.prompt('Link-Adresse (https://…, mailto:…, tel:… oder relativer Pfad):')?.trim() || '';
          if (!url) return;
          const hasScheme = /^[a-z][a-z0-9+.-]*:/i.test(url);
          const allowedScheme = /^(https?|mailto|tel):/i.test(url);
          if (/\s/.test(url) || url.startsWith('//') || (hasScheme && !allowedScheme)) {
            window.alert('Bitte eine gültige http(s)-, mailto-, tel- oder relative Adresse eingeben.');
            return;
          }
          document.execCommand(item.command, false, url);
        } else {
          document.execCommand(item.command, false, item.value ?? null);
        }
        syncRichText(field);
      });
      toolbar.appendChild(button);
    });

    field.insertBefore(toolbar, editor);
    source.hidden = true;
    editor.hidden = false;
    syncRichText(field);
    editor.addEventListener('input', () => syncRichText(field));
    editor.addEventListener('blur', () => syncRichText(field));
    editor.addEventListener('paste', (event) => {
      event.preventDefault();
      const text = event.clipboardData?.getData('text/plain') || '';
      document.execCommand('insertText', false, text);
      syncRichText(field);
    });
    editor.addEventListener('drop', (event) => event.preventDefault());
    source.form?.addEventListener('submit', () => syncRichText(field));
  });
});
