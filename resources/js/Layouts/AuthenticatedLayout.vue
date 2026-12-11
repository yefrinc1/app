<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

import ApplicationLogo from '@/Components/ApplicationLogo.vue';

const page = usePage();
const navidadActiva = computed(() => new Date().getMonth() === 11);
const luces = Array.from({ length: 28 }, (_, indice) => ({
    color: ['roja', 'dorada', 'verde', 'blanca'][indice % 4],
    retraso: `${(indice % 7) * 0.18}s`,
}));
const copos = Array.from({ length: 16 }, (_, indice) => ({
    izquierda: `${(indice * 37) % 100}%`,
    retraso: `${-((indice * 1.7) % 12)}s`,
    duracion: `${10 + (indice % 7)}s`,
    tamano: `${7 + (indice % 4) * 3}px`,
    opacidad: 0.18 + (indice % 5) * 0.08,
}));
const claseNavActiva = (activo) => activo
    ? (navidadActiva.value
        ? 'bg-gradient-to-r from-red-600 to-emerald-600 font-semibold text-white shadow-sm'
        : 'bg-red-600 font-semibold text-white shadow-sm')
    : 'text-gray-300 hover:bg-gray-800 hover:text-white';

/*
|--------------------------------------------------------------------------
| Estados del menú
|--------------------------------------------------------------------------
*/

const SIDEBAR_COLLAPSED_KEY = 'mrjuegoz.sidebar-collapsed';

const leerSidebarCollapsed = () => {
    if (typeof window === 'undefined') {
        return false;
    }

    try {
        return window.localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === '1';
    } catch {
        return false;
    }
};

const sidebarOpen = ref(false);
const sidebarCollapsed = ref(leerSidebarCollapsed());
const profileMenuOpen = ref(false);

const expandedSections = ref({
    Pedidos: false,
    Inventario: false,
    Correos: false,
    Códigos: false,
    Finanzas: false,
    Estadísticas: false,
    Jumpseller: false,
});

/*
|--------------------------------------------------------------------------
| Permisos
|--------------------------------------------------------------------------
*/

const permissions = computed(() => {
    return page.props.auth.permissions ?? [];
});

const can = (permission) => {
    if (!permission) {
        return true;
    }

    return permissions.value.includes(permission);
};

/*
|--------------------------------------------------------------------------
| Configuración del menú
|--------------------------------------------------------------------------
*/

const menuSections = computed(() => [
    {
        label: 'Pedidos',
        icon: '📦',
        items: [
            {
                label: 'Todos los pedidos',
                icon: '📋',
                route: 'pedidos.index',
                active: 'pedidos.index',
                permission: 'pedidos.ver',
            },
            {
                label: 'Crear pedido',
                icon: '➕',
                route: 'pedidos.create',
                active: 'pedidos.create',
                permission: 'pedidos.crear',
            },
            {
                label: 'Verificar pagos',
                icon: '💳',
                route: 'pedidos.pagos.pendientes',
                active: 'pedidos.pagos.*',
                permission: 'pagos.revisar',
            },
            {
                label: 'Revisar garantías',
                icon: '🛡️',
                route: 'garantias.evidencias.index',
                active: 'garantias.evidencias.*',
                permission: 'garantias.revisar',
            },
            {
                label: 'Clientes',
                icon: '👥',
                route: 'clientes.index',
                active: 'clientes.*',
                permission: 'clientes.ver',
            },
        ],
    },

    {
        label: 'Ventas',
        icon: '🛒',
        items: [
            {
                label: 'Consultar ventas',
                icon: '🧾',
                route: 'ventas.index',
                active: 'ventas.index',
                permission: 'ventas.ver',
            },
            {
                label: 'Registrar venta manual',
                icon: '💸',
                route: 'ventas.create',
                active: 'ventas.create',
                permission: 'ventas.crear',
            },
        ],
    },

    {
        label: 'Inventario',
        icon: '🎮',
        items: [
            {
                label: 'Consultar inventario',
                icon: '🧰',
                route: 'consultar-inventario',
                active: 'consultar-inventario',
                permission: 'inventario.consultar',
            },
            {
                label: 'Análisis de demanda',
                icon: '📈',
                route: 'inventario.analisis.index',
                active: 'inventario.analisis.*',
                permission: 'inventario.analisis.ver',
            },
            {
                label: 'Rotación de inventario',
                icon: '🔄',
                route: 'inventario.rotacion.index',
                active: 'inventario.rotacion.*',
                permission: 'inventario.rotacion.ver',
            },
            {
                label: 'Secundarias en Jumpseller',
                icon: '🔀',
                route: 'inventario.secundarias.index',
                active: 'inventario.secundarias.*',
                permission: 'inventario.consultar',
            },
            {
                label: 'Titulos de juegos',
                icon: '🎮',
                route: 'juegos.index',
                active: 'juegos.*',
                permission: 'inventario.titulos',
            },
        ],
    },

    {
        label: 'Cuentas',
        icon: '✉️',
        items: [
            {
                label: 'Correos principales',
                icon: '📩',
                route: 'correo-principal.index',
                active: 'correo-principal.*',
                permission: 'correos.principales',
            },
            {
                label: 'Correos madre',
                icon: '👤',
                route: 'correo-madre.index',
                active: 'correo-madre.*',
                permission: 'correos.madre',
            },
            {
                label: 'Creación completa',
                icon: '👥',
                route: 'correo-juegos.creacion-completa',
                active: 'correo-juegos.creacion-completa',
                permission: 'correos.madre',
            },
            {
                label: 'Correos globales',
                icon: '🌐',
                route: 'correo-globales.index',
                active: 'correo-globales.*',
                permission: 'correos.globales',
            },
            {
                label: 'Correos juegos',
                icon: '📧',
                route: 'correo-juegos.index',
                active: 'correo-juegos.index',
                permission: 'correos.juegos',
            },
            {
                label: 'Crear juego manual',
                icon: '➕',
                route: 'correo-juegos.crear-juego-manual',
                active: 'correo-juegos.crear-juego-manual',
                permission: 'correos.juegos.manual',
            },
        ],
    },

    {
        label: 'Códigos',
        icon: '🔐',
        items: [
            {
                label: 'Consultar códigos',
                icon: '🔒',
                route: 'codigo-verificacion.index',
                active: 'codigo-verificacion.index',
                permission: 'codigos.consultar',
            },
            {
                label: 'Generar código',
                icon: '🪄',
                route: 'codigo-verificacion.generar',
                active: 'codigo-verificacion.generar',
                permission: 'codigos.generar',
            },
            {
                label: 'Crear código manual',
                icon: '🔨',
                route: 'codigo-verificacion.create',
                active: 'codigo-verificacion.create',
                permission: 'codigos.crear',
            },
        ],
    },

    {
        label: 'Finanzas',
        icon: '💰',
        items: [
            {
                label: 'Movimientos',
                icon: '🔄',
                route: 'movimientos.index',
                active: 'movimientos.*',
                permission: 'finanzas.movimientos',
            },
            {
                label: 'Registrar pago',
                icon: '💵',
                route: 'pagos.create',
                active: 'pagos.*',
                permission: 'finanzas.ver.pago',
            },
            {
                label: 'Cerrar caja',
                icon: '🎰',
                route: 'cierre-caja.create',
                active: 'cierre-caja.create',
                permission: 'finanzas.cerrar.caja',
            },
            {
                label: 'Historial de cierres',
                icon: '📚',
                route: 'cierre-caja.index',
                active: 'cierre-caja.index',
                permission: 'finanzas.cerrar.caja.ver',
            },
            {
                label: 'Presupuestos',
                icon: '📈',
                route: 'presupuestos.index',
                active: 'presupuestos.*',
                permission: 'finanzas.presupuesto',
            },
        ],
    },

    {
        label: 'Reportes',
        icon: '📊',
        items: [
            {
                label: 'Estadística de juegos',
                icon: '🎮',
                route: 'estadistica-juegos',
                active: 'estadistica-juegos',
                permission: 'reportes.juegos',
            },
            {
                label: 'Resumen mensual',
                icon: '📝',
                route: 'resumen-mensual',
                active: 'resumen-mensual',
                permission: 'reportes.mensual',
            },
        ],
    },

    {
        label: 'Integraciones',
        icon: '🧩',
        items: [
            {
                label: 'Productos en oferta',
                icon: '🏷️',
                route: 'productos-oferta-jumpseller',
                active: 'productos-oferta-jumpseller',
                permission: 'integraciones.productos.ofertas',
            },
            {
                label: 'Exportar ofertas JSON',
                icon: '📥',
                route: 'productos-oferta-jumpseller.exportar',
                active: 'productos-oferta-jumpseller.exportar',
                permission: 'integraciones.productos.ofertas',
            },
            {
                label: 'Sincronizar productos',
                icon: '🔃',
                route: 'productos-sincronizar',
                active: 'productos-sincronizar',
                permission: 'integraciones.productos.sincronizar',
            },
            {
                label: 'Actividad de productos',
                icon: '📦',
                route: 'productos-jumpseller.actividad',
                active: 'productos-jumpseller.actividad',
                permission: 'integraciones.productos.desactivar',
            },
        ],
    },
    {
        label: 'Fidelización',
        icon: '🪙',
        items: [
            {
                label: 'MR Puntos',
                icon: '🎁',
                route: 'mr-puntos.admin.index',
                active: 'mr-puntos.admin.*',
                permission: 'puntos.ver',
            },
        ],
    },
]);

/*
|--------------------------------------------------------------------------
| Menú filtrado por permisos
|--------------------------------------------------------------------------
*/

const visibleMenuSections = computed(() => {
    return menuSections.value
        .map((section) => ({
            ...section,
            items: section.items.filter((item) => can(item.permission)),
        }))
        .filter((section) => section.items.length > 0);
});

/*
|--------------------------------------------------------------------------
| Rutas activas
|--------------------------------------------------------------------------
*/

const isRouteActive = (routePattern) => {
    return Boolean(route().current(routePattern));
};

const isSectionActive = (section) => {
    return section.items.some((item) => {
        return isRouteActive(item.active ?? item.route);
    });
};

/*
|--------------------------------------------------------------------------
| Acciones del menú
|--------------------------------------------------------------------------
*/

const guardarSidebarCollapsed = (valor) => {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        window.localStorage.setItem(SIDEBAR_COLLAPSED_KEY, valor ? '1' : '0');
    } catch {
        // Si el almacenamiento no está disponible, el menú sigue funcionando en esta página.
    }
};

watch(sidebarCollapsed, (valor) => {
    guardarSidebarCollapsed(valor);
});

const toggleSidebar = () => {
    sidebarCollapsed.value = !sidebarCollapsed.value;
};

const closeMobileSidebar = () => {
    sidebarOpen.value = false;
};

const toggleSection = (section) => {
    /*
     * Cuando el menú está contraído y se presiona una sección,
     * primero se expande el menú y luego se abre la sección.
     */
    if (sidebarCollapsed.value) {
        sidebarCollapsed.value = false;
        expandedSections.value[section.label] = true;
        return;
    }

    expandedSections.value[section.label] =
        !expandedSections.value[section.label];
};

const isSectionExpanded = (section) => {
    return expandedSections.value[section.label] ?? false;
};

/*
|--------------------------------------------------------------------------
| Abrir automáticamente la sección activa
|--------------------------------------------------------------------------
*/

const openActiveSection = () => {
    const activeSection = visibleMenuSections.value.find((section) => {
        return isSectionActive(section);
    });

    if (activeSection) {
        expandedSections.value[activeSection.label] = true;
    }
};

onMounted(() => {
    openActiveSection();
});

/*
 * El layout puede persistir entre navegaciones de Inertia.
 * Por eso observamos la URL para abrir la nueva sección activa.
 */
watch(
    () => page.url,
    () => {
        openActiveSection();
        closeMobileSidebar();
    }
);

const toggleProfileMenu = () => {
    profileMenuOpen.value = !profileMenuOpen.value;
};

const closeProfileMenu = () => {
    profileMenuOpen.value = false;
};
</script>

<template>
    <div class="relative min-h-screen bg-gray-100 lg:flex" :class="{ 'panel-navidad pt-3': navidadActiva }">
        <div
            v-if="navidadActiva"
            class="pointer-events-none fixed inset-x-0 top-0 z-[60] flex h-4 items-start justify-around"
            aria-hidden="true"
        >
            <span class="absolute inset-x-0 top-0 h-px bg-emerald-900"></span>
            <span
                v-for="(luz, indice) in luces"
                :key="indice"
                class="luz-navidad relative h-2.5 w-2.5 rounded-full"
                :class="`luz-${luz.color}`"
                :style="{ animationDelay: luz.retraso }"
            ></span>
        </div>
        <div
            v-if="navidadActiva"
            class="pointer-events-none fixed inset-0 z-20 overflow-hidden"
            aria-hidden="true"
        >
            <span
                v-for="(copo, indice) in copos"
                :key="indice"
                class="copo-nieve absolute -top-6 rounded-full bg-white"
                :style="{
                    left: copo.izquierda,
                    width: copo.tamano,
                    height: copo.tamano,
                    opacity: copo.opacidad,
                    animationDelay: copo.retraso,
                    animationDuration: copo.duracion,
                }"
            ></span>
        </div>
        <!-- Fondo oscuro móvil -->
        <Transition
            enter-active-class="transition-opacity duration-300"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-300"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="sidebarOpen"
                class="fixed inset-0 z-40 bg-black/60 lg:hidden"
                @click="closeMobileSidebar"
            />
        </Transition>

        <!-- Menú lateral -->
        <aside
            class="fixed inset-y-0 left-0 z-50 flex flex-col bg-gray-950 text-white transition-all duration-300 lg:sticky lg:top-0 lg:z-30 lg:h-screen lg:shrink-0 lg:translate-x-0"
            :class="[
                sidebarOpen
                    ? 'translate-x-0'
                    : '-translate-x-full',
                sidebarCollapsed
                    ? 'w-20'
                    : 'w-72',
                navidadActiva ? 'border-r border-emerald-900/60 shadow-[inset_-12px_0_28px_rgba(5,150,105,0.12)]' : '',
            ]"
        >
            <!-- Encabezado del menú -->
            <div
                class="flex h-16 shrink-0 items-center border-b border-gray-800 px-3"
                :class="
                    sidebarCollapsed
                        ? 'justify-center'
                        : 'justify-between'
                "
            >
                <!-- Logo -->
                <Link
                    :href="route('dashboard')"
                    class="relative flex items-center justify-center"
                    @click="closeMobileSidebar"
                >
                    <ApplicationLogo
                        :class="
                            sidebarCollapsed
                                ? 'h-10 w-10 object-contain'
                                : 'h-12 w-auto object-contain'
                        "
                    />
                    <span
                        v-if="navidadActiva"
                        class="absolute -right-2 -top-1 text-lg drop-shadow"
                    >🎅</span>
                </Link>

                <!-- Botón para contraer en escritorio -->
                <button
                    type="button"
                    class="hidden rounded-lg p-2 text-gray-400 transition hover:bg-gray-800 hover:text-white focus:outline-none focus:ring-2 focus:ring-red-500 lg:inline-flex"
                    :title="
                        sidebarCollapsed
                            ? 'Expandir menú'
                            : 'Contraer menú'
                    "
                    @click="toggleSidebar"
                >
                    <svg
                        class="h-5 w-5 transition-transform duration-300"
                        :class="{
                            'rotate-180': sidebarCollapsed,
                        }"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M11 19l-7-7 7-7M4 12h16"
                        />
                    </svg>
                </button>

                <!-- Botón cerrar móvil -->
                <button
                    type="button"
                    class="rounded-lg p-2 text-gray-400 transition hover:bg-gray-800 hover:text-white focus:outline-none focus:ring-2 focus:ring-red-500 lg:hidden"
                    @click="closeMobileSidebar"
                >
                    <svg
                        class="h-6 w-6"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M6 18L18 6M6 6l12 12"
                        />
                    </svg>
                </button>
            </div>

            <!-- Navegación -->
            <nav
                class="sidebar-scroll flex-1 overflow-y-auto overflow-x-hidden px-3 py-4"
            >
                <!-- Dashboard -->
                <Link
                    :href="route('dashboard')"
                    class="mb-2 flex items-center rounded-xl py-2.5 text-sm font-medium transition"
                    :class="[
                        sidebarCollapsed
                            ? 'justify-center px-2'
                            : 'gap-3 px-3',
                        claseNavActiva(route().current('dashboard')),
                    ]"
                    title="Dashboard"
                    @click="closeMobileSidebar"
                >
                    <span class="shrink-0 text-lg">
                        📊
                    </span>

                    <span
                        v-if="!sidebarCollapsed"
                        class="truncate"
                    >
                        Dashboard
                    </span>
                </Link>

                <!-- Secciones -->
                <div
                    v-for="section in visibleMenuSections"
                    :key="section.label"
                    class="mb-2"
                >
                    <!-- Botón principal de la sección -->
                    <button
                        type="button"
                        class="flex w-full items-center rounded-xl py-2.5 text-left text-sm font-medium transition"
                        :class="[
                            sidebarCollapsed
                                ? 'justify-center px-2'
                                : 'justify-between px-3',
                            isSectionActive(section)
                                ? (navidadActiva ? 'bg-gray-800 text-emerald-400' : 'bg-gray-800 text-red-400')
                                : 'text-gray-300 hover:bg-gray-800 hover:text-white',
                        ]"
                        :title="
                            sidebarCollapsed
                                ? section.label
                                : null
                        "
                        @click="toggleSection(section)"
                    >
                        <span
                            class="flex min-w-0 items-center"
                            :class="{
                                'gap-3': !sidebarCollapsed,
                            }"
                        >
                            <span class="shrink-0 text-lg">
                                {{ section.icon }}
                            </span>

                            <span
                                v-if="!sidebarCollapsed"
                                class="truncate"
                            >
                                {{ section.label }}
                            </span>
                        </span>

                        <!-- Flecha -->
                        <svg
                            v-if="!sidebarCollapsed"
                            class="h-4 w-4 shrink-0 transition-transform duration-200"
                            :class="{
                                'rotate-180':
                                    isSectionExpanded(section),
                            }"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M19 9l-7 7-7-7"
                            />
                        </svg>
                    </button>

                    <!-- Opciones de la sección -->
                    <Transition
                        enter-active-class="transition duration-200 ease-out"
                        enter-from-class="-translate-y-1 opacity-0"
                        enter-to-class="translate-y-0 opacity-100"
                        leave-active-class="transition duration-150 ease-in"
                        leave-from-class="translate-y-0 opacity-100"
                        leave-to-class="-translate-y-1 opacity-0"
                    >
                        <div
                            v-if="
                                !sidebarCollapsed &&
                                isSectionExpanded(section)
                            "
                            class="mt-1 space-y-1 ps-3"
                        >
                            <Link
                                v-for="item in section.items"
                                :key="item.route"
                                :href="route(item.route)"
                                class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm transition"
                                :class="claseNavActiva(isRouteActive(item.active ?? item.route))"
                                @click="closeMobileSidebar"
                            >
                                <span class="shrink-0 text-base">
                                    {{ item.icon }}
                                </span>

                                <span class="truncate">
                                    {{ item.label }}
                                </span>
                            </Link>
                        </div>
                    </Transition>
                </div>

                <!-- Notificaciones -->
                <Link
                    :href="route('notificaciones.index')"
                    class="mt-2 flex items-center rounded-xl py-2.5 text-sm font-medium transition"
                    :class="[
                        sidebarCollapsed
                            ? 'justify-center px-2'
                            : 'gap-3 px-3',
                        claseNavActiva(route().current('notificaciones.*')),
                    ]"
                    title="Notificaciones"
                    @click="closeMobileSidebar"
                >
                    <span class="shrink-0 text-lg">
                        🔔
                    </span>

                    <span
                        v-if="!sidebarCollapsed"
                        class="truncate"
                    >
                        Notificaciones
                    </span>
                </Link>
            </nav>

            <!-- Usuario -->
            <div class="relative shrink-0 border-t border-gray-800 p-3">
                <!-- Menú desplegable hacia arriba -->
                <Transition
                    enter-active-class="transition duration-150 ease-out"
                    enter-from-class="translate-y-2 opacity-0"
                    enter-to-class="translate-y-0 opacity-100"
                    leave-active-class="transition duration-100 ease-in"
                    leave-from-class="translate-y-0 opacity-100"
                    leave-to-class="translate-y-2 opacity-0"
                >
                    <div
                        v-if="profileMenuOpen"
                        class="absolute bottom-full z-50 mb-2 overflow-hidden rounded-xl border border-gray-200 bg-white py-1 shadow-xl"
                        :class="
                            sidebarCollapsed
                                ? 'left-3 w-56'
                                : 'left-3 right-3'
                        "
                    >
                        <Link
                            :href="route('profile.edit')"
                            class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 transition hover:bg-gray-100"
                            @click="closeProfileMenu"
                        >
                            <span>👤</span>
                            <span>Perfil</span>
                        </Link>

                        <Link
                            v-if="can('usuarios.administrar')"
                            :href="route('administracion.accesos.index')"
                            class="flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 transition hover:bg-gray-100"
                            @click="closeProfileMenu"
                        >
                            <span>🛡️</span>
                            <span>Roles y permisos</span>
                        </Link>

                        <div class="my-1 border-t border-gray-200" />

                        <Link
                            :href="route('logout')"
                            method="post"
                            as="button"
                            class="flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm text-red-600 transition hover:bg-red-50"
                            @click="closeProfileMenu"
                        >
                            <span>🚪</span>
                            <span>Cerrar sesión</span>
                        </Link>
                    </div>
                </Transition>

                <!-- Botón del perfil -->
                <button
                    type="button"
                    class="flex w-full items-center rounded-xl py-2 text-left transition hover:bg-gray-800 focus:outline-none focus:ring-2 focus:ring-red-500"
                    :class="
                        sidebarCollapsed
                            ? 'justify-center px-2'
                            : 'gap-3 px-3'
                    "
                    :title="
                        sidebarCollapsed
                            ? $page.props.auth.user.name
                            : null
                    "
                    @click="toggleProfileMenu"
                >
                    <!-- Avatar -->
                    <div
                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full font-bold text-white"
                        :class="navidadActiva ? 'bg-gradient-to-br from-red-600 to-emerald-600' : 'bg-red-600'"
                    >
                        {{
                            $page.props.auth.user.name
                                .charAt(0)
                                .toUpperCase()
                        }}
                    </div>

                    <template v-if="!sidebarCollapsed">
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold text-white">
                                {{ $page.props.auth.user.name }}
                            </div>

                            <div class="truncate text-xs text-gray-400">
                                {{ $page.props.auth.user.email }}
                            </div>
                        </div>

                        <svg
                            class="h-4 w-4 shrink-0 text-gray-400 transition-transform duration-200"
                            :class="{
                                'rotate-180': profileMenuOpen,
                            }"
                            fill="currentColor"
                            viewBox="0 0 20 20"
                        >
                            <path
                                fill-rule="evenodd"
                                d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                clip-rule="evenodd"
                            />
                        </svg>
                    </template>
                </button>
            </div>
        </aside>

        <!-- Contenido principal -->
        <div class="min-w-0 flex-1">
            <!-- Barra superior móvil -->
            <div
                v-if="navidadActiva"
                class="relative z-30 border-b border-red-200 bg-gradient-to-r from-red-50 via-amber-50 to-emerald-50"
            >
                <p class="px-4 py-2 text-center text-xs font-bold text-red-800 sm:text-sm">
                    🎄 Panel admin · Navidad gamer · Felices fiestas y buenas ventas 🎁
                </p>
            </div>
            <header
                class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-gray-200 bg-white px-4 shadow-sm lg:hidden"
            >
                <button
                    type="button"
                    class="rounded-lg p-2 text-gray-600 transition hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-red-500"
                    @click="sidebarOpen = true"
                >
                    <svg
                        class="h-6 w-6"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M4 6h16M4 12h16M4 18h16"
                        />
                    </svg>
                </button>

                <Link
                    :href="route('notificaciones.index')"
                    class="rounded-lg p-2 text-gray-600 transition hover:bg-gray-100"
                >
                    🔔
                </Link>
            </header>

            <!-- Encabezado de la página -->
            <header
                v-if="$slots.header"
                class="relative border-b border-gray-200 bg-white shadow-sm"
            >
                <div
                    v-if="navidadActiva"
                    class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-red-600 via-amber-400 to-emerald-600"
                ></div>
                <div
                    class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"
                >
                    <slot name="header" />
                </div>
            </header>

            <!-- Contenido -->
            <main class="min-h-screen">
                <slot />
            </main>
        </div>
    </div>
</template>

<style scoped>
/*
|--------------------------------------------------------------------------
| Scrollbar del menú lateral
|--------------------------------------------------------------------------
*/

.sidebar-scroll {
    scrollbar-width: thin;
    scrollbar-color: #374151 #030712;
}

/* Chrome, Edge, Safari */
.sidebar-scroll::-webkit-scrollbar {
    width: 8px;
}

.sidebar-scroll::-webkit-scrollbar-track {
    background: #030712;
}

.sidebar-scroll::-webkit-scrollbar-thumb {
    background-color: #374151;
    border: 2px solid #030712;
    border-radius: 9999px;
}

.sidebar-scroll::-webkit-scrollbar-thumb:hover {
    background-color: #4b5563;
}

.panel-navidad {
    background-image:
        radial-gradient(circle at 88% 8%, rgba(220, 38, 38, 0.08), transparent 24%),
        radial-gradient(circle at 12% 92%, rgba(5, 150, 105, 0.08), transparent 26%);
}

.copo-nieve {
    animation: nevar linear infinite;
    box-shadow: 0 0 8px rgba(255, 255, 255, 0.55);
}

.luz-navidad {
    animation: destellar 1.8s ease-in-out infinite alternate;
}

.luz-roja { background: #ef4444; box-shadow: 0 0 9px #ef4444; }
.luz-dorada { background: #fbbf24; box-shadow: 0 0 9px #fbbf24; }
.luz-verde { background: #34d399; box-shadow: 0 0 9px #34d399; }
.luz-blanca { background: #f8fafc; box-shadow: 0 0 9px #f8fafc; }

@keyframes nevar {
    0% { transform: translate3d(0, -5vh, 0) rotate(0deg); }
    50% { transform: translate3d(18px, 52vh, 0) rotate(180deg); }
    100% { transform: translate3d(-14px, 108vh, 0) rotate(360deg); }
}

@keyframes destellar {
    from { opacity: 0.45; transform: scale(0.82); }
    to { opacity: 1; transform: scale(1.08); }
}

@media (prefers-reduced-motion: reduce) {
    .copo-nieve, .luz-navidad { animation: none; }
    .copo-nieve { display: none; }
}
</style>
