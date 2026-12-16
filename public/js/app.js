// Kleine verbeteringen zonder build-stap.
document.addEventListener('DOMContentLoaded', () => {
  // De gedeelde tik-pc staat na iedere paginaweergave klaar voor de volgende persoon.
  const intikken = document.querySelector('form[data-intikken]');
  if (intikken) {
    const nummer = intikken.querySelector('[name="tiknummer"]');
    const code = intikken.querySelector('[name="code"]');
    const klaarVoorIntikken = () => {
      nummer.value = '';
      code.value = '';
      // Een geopende verwijderbevestiging houdt de focus op haar eigen codeveld.
      if (nummer.hasAttribute('autofocus')) nummer.focus({ preventScroll: true });
    };
    klaarVoorIntikken();
    window.addEventListener('pageshow', klaarVoorIntikken);
  }

  // De verplichting volgt het gekozen interventietype; de server controleert dit ook.
  document.querySelectorAll('select[data-interventietype]').forEach((type) => {
    const nummer = type.form?.querySelector('[data-interventienummer]');
    if (!nummer) return;
    const updateInterventienummer = () => {
      nummer.required = type.selectedOptions[0]?.dataset.interventienummerVerplicht === '1';
      nummer.labels?.forEach((label) => label.classList.toggle('required', nummer.required));
    };
    type.addEventListener('change', updateInterventienummer);
    updateInterventienummer();
  });

  // Bij een speciale lijst is geen bevelvoerder nodig.
  const speciaal = document.querySelector('input[data-speciale-lijst]');
  if (speciaal) {
    const updateBevelvoerder = () => document.querySelectorAll('[data-bevelvoerder]').forEach((groep) => {
      groep.hidden = speciaal.checked;
      groep.querySelectorAll('select').forEach((veld) => {
        veld.disabled = speciaal.checked;
        veld.required = !speciaal.checked;
        if (veld.tomselect) {
          veld.tomselect.isRequired = !speciaal.checked;
          speciaal.checked ? veld.tomselect.disable() : veld.tomselect.enable();
          veld.tomselect.refreshState();
        }
      });
    });
    speciaal.addEventListener('change', updateBevelvoerder);
    updateBevelvoerder();
  }

  // Zoekbare keuzelijsten (vervangt de oude jQuery-plugin).
  if (window.TomSelect) {
    document.querySelectorAll('select[data-zoekbaar]').forEach((el) => new TomSelect(el, { maxOptions: 500, allowEmptyOption: true }));
  }

  // Bevestiging voor gevaarlijke acties: <form data-bevestig="..." [data-bevestig-knop="..."]>
  // Toont een Bootstrap-modal in plaats van de systeemdialoog van de browser.
  const bevestigFormulieren = document.querySelectorAll('form[data-bevestig]');
  if (bevestigFormulieren.length && window.bootstrap?.Modal) {
    const modalEl = document.createElement('div');
    modalEl.className = 'modal fade';
    modalEl.id = 'bevestigModal';
    modalEl.tabIndex = -1;
    modalEl.setAttribute('aria-labelledby', 'bevestigTitel');
    modalEl.setAttribute('aria-hidden', 'true');
    modalEl.innerHTML = `
      <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title fs-5" id="bevestigTitel">Bevestigen</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Sluiten"></button></div>
        <div class="modal-body"><p class="mb-0" data-bevestig-tekst></p></div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Terug</button><button type="button" class="btn btn-danger" data-bevestig-ok>Bevestigen</button></div>
      </div></div>`;
    document.body.appendChild(modalEl);
    const modal = new bootstrap.Modal(modalEl);
    const tekst = modalEl.querySelector('[data-bevestig-tekst]');
    const ok = modalEl.querySelector('[data-bevestig-ok]');
    let teVersturen = null;

    ok.addEventListener('click', () => {
      const form = teVersturen;
      teVersturen = null;
      ok.disabled = true;
      modal.hide();
      // submit() slaat het submit-event over, zodat de modal niet opnieuw opent.
      if (form) HTMLFormElement.prototype.submit.call(form);
    });
    modalEl.addEventListener('shown.bs.modal', () => ok.focus());
    modalEl.addEventListener('hidden.bs.modal', () => { teVersturen = null; ok.disabled = false; });

    bevestigFormulieren.forEach((form) => {
      form.addEventListener('submit', (e) => {
        e.preventDefault();
        teVersturen = form;
        tekst.textContent = form.dataset.bevestig;
        ok.textContent = form.dataset.bevestigKnop || 'Bevestigen';
        modal.show();
      });
    });
  }

  // Foutmelding: enkel de velden tonen die bij het gekozen type horen.
  const type = document.querySelector('[data-fout-type]');
  if (type) {
    const rijen = document.querySelectorAll('[data-voor-type]');
    const toon = () => rijen.forEach((rij) => {
      rij.hidden = !rij.dataset.voorType.split(' ').includes(type.value);
    });
    type.addEventListener('change', toon);
    toon();
  }

  // Afdrukpagina: automatisch printen en terugkeren.
  const afdruk = document.querySelector('[data-auto-print]');
  if (afdruk) {
    window.addEventListener('afterprint', () => { if (afdruk.dataset.terug) window.location.href = afdruk.dataset.terug; });
    setTimeout(() => window.print(), 300);
  }

  // Kleur-thema volgen van het besturingssysteem.
  const mq = window.matchMedia('(prefers-color-scheme: dark)');
  const zet = () => document.documentElement.setAttribute('data-bs-theme', mq.matches ? 'dark' : 'light');
  zet();
  mq.addEventListener('change', zet);
});
