// Teksteditor voor het beheer: TipTap met een eenvoudige knoppenbalk.
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';

const ICONEN: Record<string, string> = {
  vet: '<path d="M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z"/>',
  cursief: '<path d="M19 4h-9M14 20H5M15 4 9 20"/>',
  kop: '<path d="M6 4v16M18 4v16M6 12h12"/>',
  opsomming: '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
  nummering: '<path d="M10 6h11M10 12h11M10 18h11M4 4v4M3 18h3l-3 3h3"/>',
  link: '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
  terug: '<path d="M3 7v6h6"/><path d="M3 13a9 9 0 1 0 3-7.7L3 8"/>',
};

const knop = (naam: string, label: string) =>
  `<button type="button" class="ed-knop" data-actie="${naam}" aria-label="${label}" title="${label}">
     <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONEN[naam]}</svg>
   </button>`;

export interface TekstEditor { html(): string; }

export function maakEditor(houder: HTMLElement, html: string, opWijziging: () => void, label: string): TekstEditor {
  houder.classList.add('ed');
  houder.innerHTML = `
    <div class="ed-balk" role="toolbar" aria-label="Opmaak">
      ${knop('vet', 'Vet')}${knop('cursief', 'Cursief')}${knop('kop', 'Tussenkop')}
      <span class="ed-scheiding"></span>
      ${knop('opsomming', 'Opsomming')}${knop('nummering', 'Genummerde lijst')}
      <span class="ed-scheiding"></span>
      ${knop('link', 'Link toevoegen of weghalen')}${knop('terug', 'Ongedaan maken')}
    </div>
    <div class="ed-vlak"></div>`;

  const editor = new Editor({
    element: houder.querySelector<HTMLElement>('.ed-vlak')!,
    extensions: [
      StarterKit.configure({
        heading: { levels: [2] },
        code: false,
        codeBlock: false,
        link: { openOnClick: false, autolink: true, defaultProtocol: 'https' },
      }),
    ],
    content: html || '<p></p>',
    editorProps: { attributes: { class: 'ed-tekst tekst', 'aria-label': label, 'aria-multiline': 'true', role: 'textbox' } },
    onUpdate: opWijziging,
    onSelectionUpdate: () => werkKnoppenBij(),
    onTransaction: () => werkKnoppenBij(),
  });

  const acties: Record<string, () => void> = {
    vet: () => editor.chain().focus().toggleBold().run(),
    cursief: () => editor.chain().focus().toggleItalic().run(),
    kop: () => editor.chain().focus().toggleHeading({ level: 2 }).run(),
    opsomming: () => editor.chain().focus().toggleBulletList().run(),
    nummering: () => editor.chain().focus().toggleOrderedList().run(),
    terug: () => editor.chain().focus().undo().run(),
    link: () => {
      if (editor.isActive('link')) {
        editor.chain().focus().extendMarkRange('link').unsetLink().run();
        return;
      }
      const adres = prompt('Naar welk adres moet de link gaan?\nBijvoorbeeld https://www.knvb.nl, mailto:naam@vzvvoetbal.nl of /contact/');
      if (adres) editor.chain().focus().extendMarkRange('link').setLink({ href: adres.trim() }).run();
    },
  };

  const actief: Record<string, () => boolean> = {
    vet: () => editor.isActive('bold'),
    cursief: () => editor.isActive('italic'),
    kop: () => editor.isActive('heading', { level: 2 }),
    opsomming: () => editor.isActive('bulletList'),
    nummering: () => editor.isActive('orderedList'),
    link: () => editor.isActive('link'),
  };

  function werkKnoppenBij() {
    houder.querySelectorAll<HTMLButtonElement>('.ed-knop').forEach((b) => {
      const isActief = actief[b.dataset.actie!]?.() ?? false;
      b.classList.toggle('aan', isActief);
      b.setAttribute('aria-pressed', String(isActief));
    });
  }

  houder.querySelector('.ed-balk')!.addEventListener('click', (e) => {
    const b = (e.target as HTMLElement).closest<HTMLButtonElement>('.ed-knop');
    if (b) acties[b.dataset.actie!]();
  });

  return { html: () => (editor.isEmpty ? '' : editor.getHTML()) };
}
