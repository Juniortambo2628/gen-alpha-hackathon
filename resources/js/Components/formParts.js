import { createContext } from 'react';

/** The part of a long form that is open in a PartsDialog; null on a page, where every part shows. */
export const PartContext = createContext(null);
