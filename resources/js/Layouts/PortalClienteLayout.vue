<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    mostrarNavegacion: { type: Boolean, default: true },
});
const page = usePage();
const usuario = computed(() => page.props.auth?.user);
const navidadActiva = computed(() => new Date().getMonth() === 11);
const enJuegos = computed(() => route().current('portal.index') || route().current('portal.juegos.show'));
const enPedidos = computed(() => route().current('portal.pedidos.index') || route().current('portal.pedidos.show'));
const enPuntos = computed(() => route().current('portal.puntos.*'));
const saldoPuntos = ref(Number(page.props.auth?.mr_puntos || 0));
let intervaloSaldo = null;
const consultarSaldo = async () => {
    try {
        const { data } = await axios.get(route('portal.puntos.saldo'));
        saldoPuntos.value = Number(data.saldo || 0);
        if (page.props.auth) page.props.auth.mr_puntos_pendientes = Number(data.pendientes || 0);
    } catch (_) {
        // El saldo conservado sigue visible si temporalmente no hay conexión.
    }
};
const recibirSaldo = (evento) => {
    saldoPuntos.value = Number(evento.detail?.saldo || 0);
};
const actualizarAlVolver = () => {
    if (document.visibilityState === 'visible') consultarSaldo();
};
watch(() => page.props.auth?.mr_puntos, (saldo) => {
    saldoPuntos.value = Number(saldo || 0);
});
onMounted(() => {
    if (!props.mostrarNavegacion) return;
    window.addEventListener('mr-puntos:actualizado', recibirSaldo);
    document.addEventListener('visibilitychange', actualizarAlVolver);
    intervaloSaldo = window.setInterval(consultarSaldo, 30000);
});
onUnmounted(() => {
    window.removeEventListener('mr-puntos:actualizado', recibirSaldo);
    document.removeEventListener('visibilitychange', actualizarAlVolver);
    if (intervaloSaldo) window.clearInterval(intervaloSaldo);
});
const luces = Array.from({ length: 22 }, (_, indice) => ({
    color: ['roja', 'dorada', 'verde', 'blanca'][indice % 4],
    retraso: `${(indice % 7) * 0.18}s`,
}));
const copos = Array.from({ length: 20 }, (_, indice) => ({
    izquierda: `${(indice * 37) % 100}%`,
    retraso: `${-((indice * 1.7) % 12)}s`,
    duracion: `${9 + (indice % 7)}s`,
    tamano: `${8 + (indice % 4) * 3}px`,
    opacidad: 0.22 + (indice % 5) * 0.1,
}));
const claseEnlace = (activo) => [
    'inline-flex flex-1 items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-black transition sm:flex-none',
    activo
        ? (navidadActiva.value ? 'bg-gradient-to-r from-red-600 to-emerald-600 text-white shadow-lg shadow-red-950/40' : 'bg-red-600 text-white shadow-lg shadow-red-900/40')
        : 'text-slate-300 hover:bg-white/10 hover:text-white',
].join(' ');
</script>

<template>
    <div class="relative min-h-screen overflow-hidden bg-slate-950 text-white" :class="{ 'portal-navidad': navidadActiva }">
        <div v-if="navidadActiva" class="pointer-events-none fixed inset-0 z-0 overflow-hidden" aria-hidden="true">
            <div class="absolute -left-32 top-24 h-96 w-96 rounded-full bg-emerald-600/10 blur-3xl"></div>
            <div class="absolute -right-32 top-1/3 h-[28rem] w-[28rem] rounded-full bg-red-600/10 blur-3xl"></div>
            <span
                v-for="(copo, indice) in copos"
                :key="indice"
                class="copo-nieve absolute -top-6 rounded-full bg-white"
                :style="{ left: copo.izquierda, width: copo.tamano, height: copo.tamano, opacity: copo.opacidad, animationDelay: copo.retraso, animationDuration: copo.duracion }"
            ></span>
        </div>

        <header class="sticky top-0 z-40 border-b border-white/10 bg-slate-950/95 backdrop-blur" :class="{ 'pt-2': navidadActiva }">
            <div v-if="navidadActiva" class="absolute inset-x-0 top-0 flex h-3 items-start justify-around" aria-hidden="true">
                <span class="absolute inset-x-0 top-0 h-px bg-emerald-900"></span>
                <span
                    v-for="(luz, indice) in luces"
                    :key="indice"
                    class="luz-navidad relative h-2.5 w-2.5 rounded-full"
                    :class="`luz-${luz.color}`"
                    :style="{ animationDelay: luz.retraso }"
                ></span>
            </div>
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between gap-4 py-3 sm:py-4">
                    <Link :href="route('portal.index')" class="group relative flex shrink-0 items-center gap-3">
                        <div v-if="navidadActiva" class="flex h-10 w-10 items-center justify-center rounded-xl border border-emerald-400/30 bg-gradient-to-br from-red-600 to-emerald-700 text-xl shadow-lg shadow-emerald-950/40 transition group-hover:rotate-6">🎄</div>
                        <div>
                            <p class="font-black tracking-wide">MRJUEGOZ <span v-if="navidadActiva" class="text-amber-300">✦</span></p>
                            <p class="text-xs" :class="navidadActiva ? 'text-emerald-300' : 'text-slate-400'">{{ navidadActiva ? 'Navidad gamer' : 'Portal de clientes' }}</p>
                        </div>
                    </Link>

                    <nav v-if="mostrarNavegacion" class="hidden items-center gap-1 sm:flex">
                        <Link :href="route('portal.index')" :class="claseEnlace(enJuegos)">
                            <i class="fa-solid fa-gamepad"></i>Mis juegos
                        </Link>
                        <Link :href="route('portal.pedidos.index')" :class="claseEnlace(enPedidos)">
                            <i class="fa-solid fa-receipt"></i>Mis pedidos
                        </Link>
                        <Link :href="route('portal.puntos.index')" :class="claseEnlace(enPuntos)">
                            <img src="/images/mr-puntos/moneda-mr.png" alt="" class="h-5 w-5 object-contain" />MR Puntos <span class="rounded-full bg-amber-400/20 px-2 py-0.5 text-xs text-amber-200">{{ saldoPuntos }}</span>
                        </Link>
                    </nav>

                    <div class="flex items-center gap-3">
                        <div class="hidden text-right md:block">
                            <p class="text-sm font-bold">{{ usuario?.name }}</p>
                            <p class="max-w-[220px] truncate text-xs text-slate-400">{{ usuario?.email }}</p>
                        </div>
                        <Link
                            :href="route('logout')"
                            method="post"
                            as="button"
                            class="inline-flex h-10 items-center justify-center rounded-xl border border-white/10 bg-white/5 px-4 text-sm font-bold text-slate-200 transition hover:border-red-500/50 hover:bg-red-500/10 hover:text-white"
                        >
                            <i class="fa-solid fa-right-from-bracket mr-2"></i>Salir
                        </Link>
                    </div>
                </div>

                <nav v-if="mostrarNavegacion" class="flex gap-1 pb-3 sm:hidden">
                    <Link :href="route('portal.index')" :class="claseEnlace(enJuegos)">
                        <i class="fa-solid fa-gamepad"></i>Mis juegos
                    </Link>
                    <Link :href="route('portal.pedidos.index')" :class="claseEnlace(enPedidos)">
                        <i class="fa-solid fa-receipt"></i>Mis pedidos
                    </Link>
                    <Link :href="route('portal.puntos.index')" :class="claseEnlace(enPuntos)">
                        <img src="/images/mr-puntos/moneda-mr.png" alt="" class="h-5 w-5 object-contain" />{{ saldoPuntos }} pts
                    </Link>
                </nav>
            </div>
        </header>

        <div v-if="navidadActiva" class="relative z-10 border-b border-emerald-400/10 bg-gradient-to-r from-red-950/70 via-slate-950 to-emerald-950/70">
            <div class="mx-auto flex max-w-7xl items-center justify-center gap-2 px-4 py-2 text-center text-xs font-bold text-slate-200 sm:text-sm">
                <span>🎁</span><span>¡Feliz Navidad! Que esta temporada venga cargada de juegos y buenos momentos.</span><span>🎮</span>
            </div>
        </div>

        <main class="relative z-10 mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8"><slot /></main>

        <footer class="relative z-10 border-t border-white/10 py-6 text-center text-xs text-slate-500">
            <span v-if="navidadActiva" class="text-emerald-300">🎄 MRJUEGOZ · Felices fiestas y felices partidas 🎄</span>
            <span v-else>MRJUEGOZ · Tus juegos siempre disponibles en un solo lugar</span>
        </footer>
    </div>
</template>

<style scoped>
.portal-navidad {
    background-image:
        radial-gradient(circle at 15% 15%, rgba(5, 150, 105, 0.10), transparent 30%),
        radial-gradient(circle at 85% 35%, rgba(220, 38, 38, 0.10), transparent 32%),
        linear-gradient(180deg, #020617 0%, #07130f 52%, #020617 100%);
}

.copo-nieve {
    animation: nevar linear infinite;
    box-shadow: 0 0 8px rgba(255, 255, 255, 0.45);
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
    50% { transform: translate3d(24px, 52vh, 0) rotate(180deg); }
    100% { transform: translate3d(-18px, 108vh, 0) rotate(360deg); }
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
