// Packages that ask for react/jsx-runtime get the React of the page: a bundled copy of the runtime
// makes elements that another version of React (19 in newer WordPress) refuses.
import { createElement, Fragment, type ElementType } from 'react';

export const jsx = (type: ElementType, props: Record<string, unknown>, key?: string) =>
  createElement(type, key === undefined ? props : { ...props, key });
export const jsxs = jsx;
export { Fragment };
