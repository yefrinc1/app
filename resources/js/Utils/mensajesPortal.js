const accesoInicial = (url, instrucciones) => [
    instrucciones.saludo,
    '🔐 Como es tu primera vez, abre el enlace, completa tus datos, crea tu contraseña y verifica tu correo.',
    instrucciones.pasos,
    instrucciones.cierre,
    '👇 Activa tu cuenta aquí:\n' + url,
].join('\n\n');

const accesoExistente = (url, email, instrucciones) => [
    instrucciones.saludo,
    'Tu cuenta del portal ya está registrada. No necesitas crear otra cuenta. 🔐',
    email ? '📧 Inicia sesión con ' + email + ' y tu contraseña habitual.' : '📧 Inicia sesión con tu correo y contraseña habituales.',
    instrucciones.pasos,
    instrucciones.cierre,
    '👇 Ingresa a tu portal aquí:\n' + url,
].join('\n\n');

const instalacion = {
    saludo: '🎮 Tu juego ya está listo para instalar desde el portal de MRJUEGOZ.',
    pasos: 'Cuando ingreses, abre “Mis juegos”, selecciona el juego que vas a instalar y sigue el video paso a paso. Al terminar, sube la foto o el video solicitado para conservar la garantía.',
    cierre: 'Si tienes alguna dificultad durante la instalación, estamos atentos para ayudarte. 🙌',
};

const candado = {
    saludo: '🔒 Vamos a organizar tu juego para solucionar el candado o el problema de acceso.',
    pasos: 'Cuando ingreses, abre “Mis juegos”, selecciona el juego con el problema y presiona “No funciona o tiene candado”. Allí encontrarás el video con los pasos y, si aplica, podrás generar el código de verificación.',
    cierre: 'Sigue únicamente esas indicaciones y escríbenos si el problema continúa. 🙌',
};

export const mensajeActivacionInstalacion = (url) => accesoInicial(url, instalacion);
export const mensajeIngresoInstalacion = (url, email) => accesoExistente(url, email, instalacion);
export const mensajeActivacionCandado = (url) => accesoInicial(url, candado);
export const mensajeIngresoCandado = (url, email) => accesoExistente(url, email, candado);

// Compatibilidad para pantallas que todavía usen los nombres anteriores.
export const mensajeActivacionPortal = mensajeActivacionInstalacion;
export const mensajeIngresoPortal = mensajeIngresoInstalacion;
