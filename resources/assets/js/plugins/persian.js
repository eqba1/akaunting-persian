/** Text for the few places that have no translation passed in from the server. */
export const isPersian = () => (document.documentElement.lang || '').startsWith('fa');

export default (persian, english) => isPersian() ? persian : english;
