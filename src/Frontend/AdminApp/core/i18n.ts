// Translations for core/, which must not import @wordpress/*: the web app hands its functions over
// (web/bootstrap/translations.ts, the first import of index.tsx). Until then texts stay English.

interface Translator {
  __: (text: string, domain: string) => string;
  _n: (single: string, plural: string, count: number, domain: string) => string;
  sprintf: (format: string, ...args: Array<string | number>) => string;
}

let translator: Translator = {
  __: (text) => text,
  _n: (single, plural, count) => (count === 1 ? single : plural),
  sprintf: (format, ...args) => {
    let next = 0;
    return format.replace(/%(?:(\d+)\$)?[sd]/g, (_match, position) => String(args[position ? Number(position) - 1 : next++]));
  },
};

export const setTranslator = (given: Translator): void => { translator = given; };

export const __: Translator['__'] = (text, domain) => translator.__(text, domain);
export const _n: Translator['_n'] = (single, plural, count, domain) => translator._n(single, plural, count, domain);
export const sprintf: Translator['sprintf'] = (format, ...args) => translator.sprintf(format, ...args);
