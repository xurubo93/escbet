/**
 * @file
 * ESC-Bet – globales JS.
 *
 * - Notiz-Toggle: 📝-Button blendet zugehörigen .escbet-note__editor ein/aus.
 *   Funktioniert auf jeder Seite (Tippabgabe, Detailansicht, …).
 */
(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.escbet = {
    attach(context) {
      once('escbet-note-toggle', '[data-escbet-note-toggle]', context).forEach((btn) => {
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
      });
    },
  };
})(Drupal, once);
