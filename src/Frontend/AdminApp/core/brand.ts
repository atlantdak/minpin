// The brand people see: name, logo, square icon. The server decides it (Brand.php) and sends it in the
// boot payload; index.tsx hands it over before anything is drawn. Colors come as CSS instead.
import type { BootPayload } from './types/boot-payload';

type Brand = BootPayload['brand'];

let current: Brand = { name: '', logo: '', icon: '', sign: '', hasMascot: false };

export const setBrand = (given: Brand): void => { current = given; };
export const brand = (): Brand => current;
