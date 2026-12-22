import { describe, expect, it } from 'vitest';
import { serialize, type ExportMeta } from '../../src/svelte/lib/export';
import type { Doc } from '../../src/svelte/lib/types';

const meta: ExportMeta = {
  query: 'history',
  found: 1,
  filters: {},
  yearFrom: null,
  yearTo: null,
  facetLabels: {},
};

describe('export serializers', () => {
  it('prevents newlines from injecting RIS fields', () => {
    const doc: Doc = { id: '1', title: 'Title\r\nER  - injected', author_ss: ['Doe\nAU  - Bad'] };
    const ris = serialize('ris', [doc], meta, 'publication', '/s/site/item');
    expect(ris).not.toContain('\nER  - injected');
    expect(ris).not.toContain('\nAU  - Bad');
  });

  it('keeps one plain-text record per line', () => {
    const doc: Doc = { id: '3', title: 'Real title\n- Forged record', author_ss: ['Doe'] };
    const txt = serialize('txt', [doc], meta, 'publication', '/s/site/item');
    expect(txt).not.toContain('\n- Forged record');
    expect(txt.split('\n').filter((line) => line.startsWith('- '))).toHaveLength(1);
  });

  it('escapes TeX specials and keeps a name holding "and" whole', () => {
    const doc: Doc = {
      id: '9',
      title: 'x^2 ~ 50% & more',
      author_ss: ['Institute for Peace, Security and Development', 'Doe, Jane'],
    };
    const bib = serialize('bibtex', [doc], meta, 'publication', '/s/site/item');
    expect(bib).toContain('title = {x\\^{}2 \\textasciitilde{} 50\\% \\& more}');
    expect(bib).toContain(
      'author = {{Institute for Peace, Security and Development} and Doe, Jane}',
    );
  });

  it('leaves BibTeX doi and url verbatim', () => {
    const doc: Doc = { id: '4', title: 'A_title', doi_s: '10.1000/abc_def%1' };
    const bib = serialize('bibtex', [doc], meta, 'publication', '/s/site/item');
    expect(bib).toContain('doi = {10.1000/abc_def%1}');
    expect(bib).toContain('title = {A\\_title}');
  });

  it('cites a page range as pages and a page count as a total', () => {
    const chapter: Doc = { id: '5', title: 'Chapter', type_s: 'Book Section', pages_s: '185–209' };
    const book: Doc = { id: '6', title: 'Monograph', type_s: 'Book', pages_s: '370 pp.' };
    const ris = serialize('ris', [chapter, book], meta, 'publication', '/s/site/item');
    expect(ris).toContain('SP  - 185');
    expect(ris).toContain('EP  - 209');
    expect(ris).not.toContain('370 pp.');
    const bib = serialize('bibtex', [chapter, book], meta, 'publication', '/s/site/item');
    expect(bib).toContain('pages = {185--209}');
    expect(bib).toContain('pagetotal = {370}');
    expect(bib).not.toContain('pages = {370');
  });

  it('cites a book section and a conference paper inside their volumes', () => {
    const section: Doc = {
      id: '8',
      title: 'A chapter',
      type_s: 'Book Section',
      container_ss: ['Edited volume'],
      publisher_ss: ['Brill'],
    };
    const paper: Doc = {
      id: '9',
      title: 'A paper',
      type_s: 'Conference paper',
      container_ss: ['Proceedings of DH 2025'],
      publisher_ss: ['ADHO'],
    };
    const bib = serialize('bibtex', [section, paper], meta, 'publication', '/s/site/item');
    expect(bib).toContain('@incollection{dre8');
    expect(bib).toContain('booktitle = {Edited volume}');
    expect(bib).toContain('@inproceedings{dre9');
    expect(bib).toContain('booktitle = {Proceedings of DH 2025}');
    expect(bib).toContain('publisher = {ADHO}');
    expect(bib).not.toContain('howpublished');
    expect(serialize('ris', [section], meta, 'publication', '/s/site/item')).toContain(
      'TY  - CHAP',
    );
  });

  it("names a filter in the header as its chip does, not by the field's id", () => {
    const txt = serialize(
      'txt',
      [{ id: '1', title: 'A record' }],
      { ...meta, filters: { project_id_s: ['1797'] } },
      'item',
      '/s/site/item',
    );
    expect(txt).not.toContain('project_id_s:');
    expect(txt).toContain('Project: 1797');
  });

  it('keeps a corporate creator whole in a BibTeX name list', () => {
    const doc: Doc = {
      id: '7',
      title: 'Report',
      author_ss: ['Ministry of Health and Public Hygiene', 'Doe, Jane'],
    };
    const bib = serialize('bibtex', [doc], meta, 'publication', '/s/site/item');
    expect(bib).toContain('author = {{Ministry of Health and Public Hygiene} and Doe, Jane}');
  });

  describe('a research item is cited where its record page cites it', () => {
    const page = `${window.location.origin}/s/site/item/5`;
    const held = 'https://collections.uni-bayreuth.de/item/42';

    it('at its holder’s address, with the DOI kept as the DOI', () => {
      const doc: Doc = {
        id: '5',
        title: 'Photograph',
        doi_s: 'https://doi.org/10.5281/zenodo.1',
        url_s: held,
      };
      const ris = serialize('ris', [doc], meta, 'item', '/s/site/item');
      expect(ris.indexOf(`UR  - ${held}`)).toBeLessThan(ris.indexOf(`UR  - ${page}`));
      expect(ris).toContain('DO  - 10.5281/zenodo.1');
      const bib = serialize('bibtex', [doc], meta, 'item', '/s/site/item');
      expect(bib).toContain(`url = {${held}}`);
      expect(bib).toContain(`note = {Available at: ${page}}`);
      const txt = serialize('txt', [doc], meta, 'item', '/s/site/item');
      expect(txt).toContain(held);
      expect(txt).not.toContain(page);
    });

    it('at its DOI when it has no holder’s address', () => {
      const doc: Doc = { id: '5', title: 'Recording', doi_s: '10.5281/zenodo.2' };
      const bib = serialize('bibtex', [doc], meta, 'item', '/s/site/item');
      expect(bib).toContain('url = {https://doi.org/10.5281/zenodo.2}');
      expect(bib).toContain('doi = {10.5281/zenodo.2}');
    });

    it('at its page here when it has neither', () => {
      const doc: Doc = { id: '5', title: 'Manuscript', url_s: 'javascript:alert(1)' };
      const bib = serialize('bibtex', [doc], meta, 'item', '/s/site/item');
      expect(bib).toContain(`url = {${page}}`);
      expect(bib).not.toContain('note');
      expect(bib).not.toContain('javascript:');
    });
  });

  it('exports each thesis as its own degree', () => {
    const thesis = (id: string, type_s: string): Doc => ({
      id,
      title: `${type_s} title`,
      type_s,
      publisher_ss: ['Universität Bayreuth'],
    });
    const docs = [
      thesis('1', 'Doctoral thesis'),
      thesis('2', 'Habilitation'),
      thesis('3', "Master's thesis"),
      thesis('4', "Bachelor's thesis"),
    ];
    const bib = serialize('bibtex', docs, meta, 'publication', '/s/site/item');
    expect(bib).toMatch(/@phdthesis\{dre1,[^@]*type = \{Doctoral thesis\}/);
    expect(bib).toMatch(/@phdthesis\{dre2,[^@]*type = \{Habilitation\}/);
    expect(bib).toMatch(/@mastersthesis\{dre3,[^@]*type = \{Master's thesis\}/);
    expect(bib).toMatch(/@mastersthesis\{dre4,[^@]*type = \{Bachelor's thesis\}/);
    expect(bib).toMatch(/@mastersthesis\{dre4,[^@]*school = \{Universität Bayreuth\}/);
    const ris = serialize(
      'ris',
      [thesis('4', "Bachelor's thesis")],
      meta,
      'publication',
      '/s/site/item',
    );
    expect(ris).toContain('TY  - THES');
    expect(ris).toContain("M3  - Bachelor's thesis");
  });

  it('keeps guests and translators out of the editors', () => {
    const episode: Doc = {
      id: '6',
      title: 'Episode',
      host_ss: ['Host, Hana'],
      guest_ss: ['Guest, Gil', 'Guest, Gia'],
    };
    const podcastBib = serialize('bibtex', [episode], meta, 'podcast', '/s/site/item');
    expect(podcastBib).not.toContain('editor');
    expect(podcastBib).toContain('Guests: Guest, Gil; Guest, Gia');
    const podcastRis = serialize('ris', [episode], meta, 'podcast', '/s/site/item');
    expect(podcastRis).not.toContain('A2  -');
    expect(podcastRis).toContain('N1  - Guests: Guest, Gil; Guest, Gia');

    const poem: Doc = {
      id: '7',
      title: 'Poem',
      author_ss: ['Poet, Pat'],
      translator_ss: ['Translator, Tom'],
    };
    const chronicleBib = serialize('bibtex', [poem], meta, 'chronicle', '/s/site/item');
    expect(chronicleBib).not.toContain('editor');
    expect(chronicleBib).toContain('translator = {Translator, Tom}');
    const chronicleRis = serialize('ris', [poem], meta, 'chronicle', '/s/site/item');
    expect(chronicleRis).not.toContain('A2  -');
    expect(chronicleRis).toContain('A4  - Translator, Tom');
  });

  it('drops unsafe external media URLs', () => {
    const doc: Doc = { id: '2', title: 'Episode', url_s: 'javascript:alert(1)' };
    const ris = serialize('ris', [doc], meta, 'podcast', '/s/site/item');
    expect(ris).not.toContain('javascript:');
    expect(ris).toContain(`UR  - ${window.location.origin}/s/site/item/2`);
  });
});
