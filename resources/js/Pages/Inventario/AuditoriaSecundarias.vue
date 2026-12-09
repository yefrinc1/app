<script setup>
import { reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import LayoutPageHeader from '@/Layouts/LayoutPageHeader.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import FormSelect from '@/Pages/Pedidos/Components/FormSelect.vue';
import Pagination from '@/Pages/Pedidos/Components/Pagination.vue';
import SectionCard from '@/Pages/Pedidos/Components/SectionCard.vue';

const props = defineProps({
    resultados: Object,
    resumen: Object,
    filtros: Object,
    consultado_at: String,
    error: String,
});

const form = reactive({
    buscar: props.filtros.buscar ?? '',
    estado: props.filtros.estado ?? 'pendientes',
});
const estados = {
    agregar_secundaria: { texto: 'Agregar secundaria', clase: 'bg-emerald-100 text-emerald-800 ring-emerald-200', icono: 'fa-solid fa-circle-plus' },
    quitar_secundaria: { texto: 'Quitar secundaria', clase: 'bg-red-100 text-red-800 ring-red-200', icono: 'fa-solid fa-circle-minus' },
    sin_producto: { texto: 'No existe en Jumpseller', clase: 'bg-amber-100 text-amber-800 ring-amber-200', icono: 'fa-solid fa-triangle-exclamation' },
    producto_inactivo: { texto: 'Producto inactivo', clase: 'bg-gray-200 text-gray-700 ring-gray-300', icono: 'fa-solid fa-ban' },
    correcto: { texto: 'Sin cambios', clase: 'bg-blue-100 text-blue-800 ring-blue-200', icono: 'fa-solid fa-circle-check' },
};
const estado = clave => estados[clave] ?? estados.correcto;
const params = () => Object.fromEntries(Object.entries(form).filter(([, valor]) => valor !== '' && valor !== null));
let temporizador;
const consultar = (inmediato = false) => {
    clearTimeout(temporizador);
    temporizador = setTimeout(() => router.get(route('inventario.secundarias.index'), params(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    }), inmediato ? 0 : 350);
};
const limpiar = () => {
    Object.assign(form, { buscar: '', estado: 'pendientes' });
    consultar(true);
};
const actualizar = () => router.get(route('inventario.secundarias.index'), { ...params(), actualizar: 1 }, {
    preserveScroll: true,
    replace: true,
});
const fecha = valor => valor ? new Date(valor).toLocaleString('es-CO', { dateStyle: 'medium', timeStyle: 'short' }) : 'Sin consulta';
</script>

<template>
    <Head title="Secundarias en Jumpseller" />
    <LayoutPageHeader>
        <template #titulo-pagina>
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800"><i class="fa-solid fa-code-compare mr-2 text-red-600"></i>Secundarias en Jumpseller</h2>
                <p class="mt-1 text-sm font-normal text-gray-500">Compara los cupos secundarios reales del inventario con lo que se ofrece en la tienda.</p>
            </div>
        </template>

        <template #contenido-pagina>
            <div class="space-y-6">
                <div v-if="error" class="rounded-2xl border border-red-200 bg-red-50 p-5 text-red-800">
                    <p class="font-black"><i class="fa-solid fa-triangle-exclamation mr-2"></i>No se pudo completar la auditoría</p>
                    <p class="mt-1 text-sm">{{ error }}</p>
                </div>

                <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article class="rounded-2xl border border-emerald-100 bg-white p-5 shadow-sm"><p class="text-sm font-semibold text-gray-500">Agregar en Jumpseller</p><p class="mt-2 text-3xl font-black text-emerald-600">{{ resumen.agregar }}</p><p class="mt-1 text-xs text-gray-400">Hay secundaria disponible</p></article>
                    <article class="rounded-2xl border border-red-100 bg-white p-5 shadow-sm"><p class="text-sm font-semibold text-gray-500">Quitar de Jumpseller</p><p class="mt-2 text-3xl font-black text-red-600">{{ resumen.quitar }}</p><p class="mt-1 text-xs text-gray-400">Se ofrece sin tener cupo</p></article>
                    <article class="rounded-2xl border border-amber-100 bg-white p-5 shadow-sm"><p class="text-sm font-semibold text-gray-500">Sin producto activo</p><p class="mt-2 text-3xl font-black text-amber-600">{{ resumen.sin_producto }}</p><p class="mt-1 text-xs text-gray-400">Requieren revisión manual</p></article>
                    <article class="rounded-2xl border border-blue-100 bg-white p-5 shadow-sm"><p class="text-sm font-semibold text-gray-500">Sin cambios</p><p class="mt-2 text-3xl font-black text-blue-600">{{ resumen.correctos }}</p><p class="mt-1 text-xs text-gray-400">Inventario y tienda coinciden</p></article>
                </section>

                <SectionCard title="Cómo se determina el cupo" description="Una secundaria está disponible solamente cuando la misma cuenta tiene Primaria PS4 = 2, Primaria PS5 = 2, Secundaria = 0 y está disponible." icon="fa-solid fa-circle-info text-blue-500">
                    <template #actions><p class="text-xs font-semibold text-gray-500">Jumpseller consultado: {{ fecha(consultado_at) }}</p></template>
                    <form class="grid gap-4 md:grid-cols-[minmax(0,1fr)_260px_auto] md:items-end" @submit.prevent="consultar(true)">
                        <div><InputLabel for="buscar-secundaria" value="Buscar juego" /><TextInput id="buscar-secundaria" v-model="form.buscar" class="mt-1 block w-full" placeholder="Nombre del juego..." @input="consultar()" /></div>
                        <FormSelect id="estado-secundaria" v-model="form.estado" label="Estado" @change="consultar(true)">
                            <option value="pendientes">Solo pendientes</option>
                            <option value="agregar_secundaria">Agregar secundaria</option>
                            <option value="quitar_secundaria">Quitar secundaria</option>
                            <option value="sin_producto">No existe en Jumpseller</option>
                            <option value="producto_inactivo">Producto inactivo</option>
                            <option value="correcto">Sin cambios</option>
                            <option value="todos">Todos los juegos</option>
                        </FormSelect>
                        <div class="flex gap-2">
                            <SecondaryButton type="button" @click="limpiar"><i class="fa-solid fa-eraser mr-2"></i>Limpiar</SecondaryButton>
                            <PrimaryButton type="button" @click="actualizar"><i class="fa-solid fa-rotate mr-2"></i>Actualizar Jumpseller</PrimaryButton>
                        </div>
                    </form>
                </SectionCard>

                <SectionCard title="Resultado de la comparación" :description="`${resumen.pendientes} juego(s) requieren revisión.`" icon="fa-solid fa-list-check text-red-500">
                    <div class="overflow-x-auto rounded-xl border border-gray-100">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gradient-to-r from-gray-50 to-red-50 text-left text-xs uppercase tracking-wide text-gray-500"><tr><th class="p-4">Juego</th><th class="p-4 text-center">Inventario</th><th class="p-4 text-center">Jumpseller</th><th class="p-4">Acción recomendada</th></tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="fila in resultados.data" :key="fila.clave" class="hover:bg-gray-50/80">
                                    <td class="p-4"><div class="flex min-w-[260px] items-center gap-3"><img v-if="fila.imagen" :src="fila.imagen" :alt="fila.juego" class="h-14 w-11 rounded-lg object-cover" /><div v-else class="flex h-14 w-11 items-center justify-center rounded-lg bg-gray-100 text-gray-400"><i class="fa-solid fa-gamepad"></i></div><div><p class="font-black text-gray-900">{{ fila.juego }}</p><p class="mt-1 text-xs text-gray-400">{{ fila.cuentas_activas }} cuentas activas <span v-if="fila.jumpseller_ids.length">· ID {{ fila.jumpseller_ids.join(', ') }}</span></p></div></div></td>
                                    <td class="p-4 text-center"><p class="text-xl font-black" :class="fila.secundarias_disponibles ? 'text-emerald-600' : 'text-gray-500'">{{ fila.secundarias_disponibles }}</p><p class="text-xs text-gray-500">secundarias disponibles</p><p class="mt-1 text-xs text-gray-400">{{ fila.primarias_completas }} cuentas con ambas primarias llenas · {{ fila.secundarias_ocupadas }} ocupadas</p></td>
                                    <td class="p-4 text-center"><span class="rounded-full px-3 py-1 text-xs font-bold" :class="fila.ofrece_secundaria ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600'">{{ fila.ofrece_secundaria ? 'Sí ofrece secundaria' : 'No ofrece secundaria' }}</span><p class="mt-2 text-xs" :class="fila.producto_activo ? 'text-emerald-600' : 'text-gray-400'">{{ fila.producto_activo ? 'Producto activo' : fila.existe_jumpseller ? 'Producto inactivo' : 'No encontrado' }}</p></td>
                                    <td class="p-4"><span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-black ring-1" :class="estado(fila.estado).clase"><i :class="estado(fila.estado).icono"></i>{{ estado(fila.estado).texto }}</span><a v-if="fila.url" :href="fila.url" target="_blank" rel="noopener noreferrer" class="mt-2 block text-xs font-bold text-blue-600 hover:underline">Ver en mrjuegoz.com <i class="fa-solid fa-arrow-up-right-from-square ml-1"></i></a><Link :href="route('consultar-inventario',{search:fila.juego,alcance:'todas',orden:'juego'})" class="mt-2 block text-xs font-bold text-red-600 hover:underline">Consultar inventario</Link></td>
                                </tr>
                                <tr v-if="!resultados.data.length"><td colspan="4" class="p-12 text-center text-gray-500"><i class="fa-solid fa-circle-check mb-3 text-3xl text-emerald-400"></i><p>No hay juegos para este filtro.</p></td></tr>
                            </tbody>
                        </table>
                    </div>
                    <Pagination class="mt-4" :links="resultados.links" />
                </SectionCard>
            </div>
        </template>
    </LayoutPageHeader>
</template>
