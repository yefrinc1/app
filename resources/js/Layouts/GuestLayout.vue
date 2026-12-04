<script setup>
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const navidadActiva = computed(() => new Date().getMonth() === 11);
const luces = Array.from({ length: 24 }, (_, indice) => ({
    color: ['roja', 'dorada', 'verde', 'blanca'][indice % 4],
    retraso: `${(indice % 7) * 0.18}s`,
}));
const copos = Array.from({ length: 24 }, (_, indice) => ({
    izquierda: `${(indice * 37) % 100}%`, retraso: `${-((indice * 1.7) % 12)}s`,
    duracion: `${9 + (indice % 7)}s`, tamano: `${8 + (indice % 4) * 3}px`,
    opacidad: 0.22 + (indice % 5) * 0.1,
}));
</script>

<template>
    <div class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden px-4 py-10" :class="navidadActiva ? 'acceso-navidad bg-slate-950' : 'bg-gray-100'">
        <div v-if="navidadActiva" class="pointer-events-none fixed inset-0 overflow-hidden" aria-hidden="true">
            <div class="absolute -left-32 top-20 h-96 w-96 rounded-full bg-emerald-600/15 blur-3xl"></div>
            <div class="absolute -right-32 top-1/3 h-[28rem] w-[28rem] rounded-full bg-red-600/15 blur-3xl"></div>
            <span v-for="(copo, indice) in copos" :key="indice" class="copo-nieve absolute -top-6 rounded-full bg-white" :style="{ left:copo.izquierda, width:copo.tamano, height:copo.tamano, opacity:copo.opacidad, animationDelay:copo.retraso, animationDuration:copo.duracion }"></span>
        </div>

        <div v-if="navidadActiva" class="pointer-events-none fixed inset-x-0 top-0 z-20 flex h-4 items-start justify-around" aria-hidden="true">
            <span class="absolute inset-x-0 top-0 h-px bg-emerald-900"></span>
            <span v-for="(luz, indice) in luces" :key="indice" class="luz-navidad relative h-3 w-3 rounded-full" :class="`luz-${luz.color}`" :style="{ animationDelay:luz.retraso }"></span>
        </div>

        <div class="relative z-10 flex w-full max-w-md flex-col items-center">
            <div v-if="navidadActiva" class="mb-4 inline-flex items-center gap-2 rounded-full border border-emerald-400/20 bg-emerald-950/70 px-4 py-2 text-xs font-black uppercase tracking-[.18em] text-emerald-200 shadow-lg shadow-emerald-950/40">
                <span>🎄</span> Navidad gamer <span>🎮</span>
            </div>

            <Link href="/" class="group relative">
                <div v-if="navidadActiva" class="absolute -inset-3 rounded-full bg-gradient-to-br from-red-500 via-amber-300 to-emerald-500 opacity-70 blur-md transition group-hover:opacity-100"></div>
                <div class="relative flex h-32 w-32 items-center justify-center overflow-hidden rounded-full border-4 bg-white p-3 shadow-2xl" :class="navidadActiva ? 'border-amber-300 shadow-red-950/50' : 'border-white'">
                    <ApplicationLogo class="h-full w-full object-contain" />
                </div>
                <span v-if="navidadActiva" class="absolute -right-3 -top-3 text-4xl drop-shadow-lg">🎅</span>
            </Link>

            <div v-if="navidadActiva" class="mt-5 text-center text-white">
                <p class="text-2xl font-black tracking-wide">MRJUEGOZ <span class="text-amber-300">✦</span></p>
                <p class="mt-1 text-sm text-emerald-300">Tus juegos y beneficios en un solo lugar</p>
            </div>

            <div class="relative mt-6 w-full overflow-hidden rounded-3xl bg-white px-6 py-7 shadow-2xl sm:px-8" :class="navidadActiva ? 'border border-red-200 shadow-red-950/40' : 'border border-gray-100'">
                <div v-if="navidadActiva" class="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r from-red-600 via-amber-400 to-emerald-600"></div>
                <div v-if="navidadActiva" class="pointer-events-none absolute -right-16 -top-16 h-36 w-36 rounded-full bg-red-500/10 blur-2xl"></div>
                <div v-if="navidadActiva" class="pointer-events-none absolute -bottom-16 -left-16 h-36 w-36 rounded-full bg-emerald-500/10 blur-2xl"></div>
                <div class="relative"><slot /></div>
            </div>

            <p v-if="navidadActiva" class="mt-6 text-center text-xs font-semibold text-slate-300">🎁 Que esta Navidad venga cargada de juegos y buenos momentos.</p>
        </div>
    </div>
</template>

<style scoped>
.acceso-navidad { background-image: radial-gradient(circle at 15% 15%, rgba(5,150,105,.13), transparent 30%), radial-gradient(circle at 85% 35%, rgba(220,38,38,.13), transparent 32%), linear-gradient(180deg,#020617 0%,#07130f 52%,#020617 100%); }
.copo-nieve { animation: nevar linear infinite; box-shadow:0 0 8px rgba(255,255,255,.45); }
.luz-navidad { animation:destellar 1.8s ease-in-out infinite alternate; }
.luz-roja { background:#ef4444; box-shadow:0 0 10px #ef4444; }
.luz-dorada { background:#fbbf24; box-shadow:0 0 10px #fbbf24; }
.luz-verde { background:#22c55e; box-shadow:0 0 10px #22c55e; }
.luz-blanca { background:#fff; box-shadow:0 0 10px #fff; }
@keyframes nevar { from { transform:translateY(-5vh) rotate(0deg); } to { transform:translateY(110vh) rotate(360deg); } }
@keyframes destellar { from { opacity:.35; transform:scale(.75); } to { opacity:1; transform:scale(1.15); } }
@media (prefers-reduced-motion: reduce) { .copo-nieve,.luz-navidad { animation:none; } }
</style>
