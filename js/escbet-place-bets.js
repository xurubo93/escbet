/**
 * @file
 * Drag-and-Drop für die ESC-Tipp-Eingabe inkl. Notizfeldern.
 *
 * - Hängt SortableJS an <ol data-escbet-sortable> und schreibt nach jedem
 *   Sort-Event die aktuelle Song-Reihenfolge in das hidden Field
 *   data-escbet-song-order.
 * - Verwaltet Notiz-Toggle (📝-Icon) je Song.
 * - Warnt bei ungespeicherten Änderungen (sticky Banner + beforeunload).
 */
(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.escbetPlaceBets = {
    attach(context) {
      once('escbet-sortable', '[data-escbet-sortable]', context).forEach(setupList);
      once('escbet-note-toggle', '[data-escbet-note-toggle]', context).forEach(setupNoteToggle);
    },
  };

  function setupList(list) {
    const locked = list.getAttribute('data-locked') === 'true';
    const form   = list.closest('form');
    const orderField = form ? form.querySelector('[data-escbet-song-order]') : null;
    const banner = form ? form.querySelector('[data-escbet-unsaved]') : null;

    if (!locked && typeof Sortable !== 'undefined') {
      Sortable.create(list, {
        animation: 150,
        handle: '.escbet-songlist__row',
        filter: '.escbet-note__toggle, .escbet-note__editor, .escbet-note__textarea',
        preventOnFilter: false,
        ghostClass: 'sortable-ghost',
        chosenClass: 'sortable-chosen',
        dragClass: 'sortable-drag',
        delay: 100,
        delayOnTouchOnly: true,
        touchStartThreshold: 5,
        // forceFallback erzwingt das Touch-/Maus-Fallback überall (statt nativem HTML5-Drag).
        // Damit feuert der Autoscroll auf Mobile zuverlässig.
        forceFallback: true,
        scroll: true,
        scrollSensitivity: 80,
        scrollSpeed: 20,
        bubbleScroll: true,
        // Live während des Drags: Rang-Nummern sofort neu vergeben.
        onChange() {
          updateOrder(list, orderField);
        },
        onEnd() {
          updateOrder(list, orderField);
          checkDirty();
        },
      });
    }
    else if (!locked) {
      console.warn('[escbet] SortableJS nicht verfügbar. Drag&Drop deaktiviert.');
    }

    // Initialer Sync (z.B. nach Browser-Back).
    updateOrder(list, orderField);

    if (!form) {
      return;
    }

    // Snapshot des Ausgangszustands.
    const initialOrder = orderField ? orderField.value : '';
    const initialNotes = {};
    form.querySelectorAll('.escbet-note__textarea').forEach((ta) => {
      const sid = noteSongId(ta);
      if (sid !== null) {
        initialNotes[sid] = ta.value;
      }
    });

    let dirty = false;

    function checkDirty() {
      const currentOrder = orderField ? orderField.value : '';
      let changed = currentOrder !== initialOrder;
      if (!changed) {
        form.querySelectorAll('.escbet-note__textarea').forEach((ta) => {
          const sid = noteSongId(ta);
          if (sid !== null && (initialNotes[sid] || '') !== ta.value) {
            changed = true;
          }
        });
      }
      dirty = changed;
      if (banner) {
        if (changed) {
          banner.removeAttribute('hidden');
        }
        else {
          banner.setAttribute('hidden', '');
        }
      }
    }

    // Textarea-Eingaben: Indikator + Dirty-Check.
    form.querySelectorAll('.escbet-note__textarea').forEach((ta) => {
      ta.addEventListener('input', () => {
        const item = ta.closest('.escbet-songlist__item');
        const btn  = item ? item.querySelector('[data-escbet-note-toggle]') : null;
        if (btn) {
          syncNoteIndicator(btn, ta.parentElement);
        }
        checkDirty();
      });
    });

    // Warnung beim Verlassen der Seite.
    window.addEventListener('beforeunload', (e) => {
      if (dirty) {
        e.preventDefault();
        e.returnValue = '';
      }
    });

    // Beim Absenden Dirty-Flag löschen, sonst warnt der Browser beim Redirect.
    form.addEventListener('submit', () => {
      dirty = false;
    });
  }

  function setupNoteToggle(btn) {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const item = btn.closest('.escbet-songlist__item');
      if (!item) {
        return;
      }
      const editor = item.querySelector('.escbet-note__editor');
      if (!editor) {
        return;
      }
      const isOpen = !editor.hasAttribute('hidden');
      if (isOpen) {
        editor.setAttribute('hidden', '');
        btn.setAttribute('aria-expanded', 'false');
        syncNoteIndicator(btn, editor);
      }
      else {
        editor.removeAttribute('hidden');
        btn.setAttribute('aria-expanded', 'true');
        const ta = editor.querySelector('textarea');
        if (ta) {
          ta.focus();
        }
      }
    });
  }

  function updateOrder(list, field) {
    // Den Drag-Clone (SortableJS-Klasse "sortable-drag") rausfiltern, sonst
    // wird er bei forceFallback mitgezählt und das gezogene Item bekommt Rang N+1.
    const items = Array.from(list.querySelectorAll('[data-song-id]'))
      .filter((el) => !el.classList.contains('sortable-drag'));
    if (field) {
      field.value = items.map((el) => el.getAttribute('data-song-id')).join(',');
    }
    items.forEach((item, idx) => {
      const rankEl = item.querySelector('.escbet-songlist__rank');
      if (rankEl) {
        rankEl.textContent = String(idx + 1);
      }
    });
  }

  function noteSongId(ta) {
    const li = ta.closest('[data-song-id]');
    return li ? li.getAttribute('data-song-id') : null;
  }

  function syncNoteIndicator(btn, editor) {
    const ta = editor ? editor.querySelector('textarea') : null;
    const hasNote = ta && ta.value.trim() !== '';
    btn.classList.toggle('escbet-note__toggle--has-note', !!hasNote);
  }
})(Drupal, once);
