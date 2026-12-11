export const monedaMadreDe = (valor) => (String(valor || 'USD').toUpperCase() === 'TRY' ? 'TRY' : 'USD');

export const etiquetaMonedaMadre = (valor) => (monedaMadreDe(valor) === 'TRY' ? 'TRY · Lira turca' : 'USD · Dólar');

export const claseBadgeMonedaMadre = (valor) => (monedaMadreDe(valor) === 'TRY'
    ? 'bg-gradient-to-r from-red-100 via-rose-100 to-red-200 text-red-900'
    : 'bg-gradient-to-r from-yellow-100 to-yellow-200 text-yellow-900');
