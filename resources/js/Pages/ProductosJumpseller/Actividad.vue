<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import DangerButton from '@/Components/DangerButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import LayoutPageHeader from '@/Layouts/LayoutPageHeader.vue';
import FormSelect from '@/Pages/Pedidos/Components/FormSelect.vue';
import SectionCard from '@/Pages/Pedidos/Components/SectionCard.vue';
import { Head, useForm } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    productos: { type: Array, default: () => [] },
    resumen: { type: Object, required: true },
    error: String,
    mensaje: String,
    tipo: { type: String, default: 'success' },
});

const filtroVentas = ref('sin_ventas');
const busqueda = ref('');
const pagina = ref(1);
const porPagina = 50;
const form = useForm({ ids: [] });

const productosFiltrados = computed(() => {
    const termino = busqueda.value.trim().toLocaleLowerCase('es');

    return props.productos.filter((producto) => {
        const coincideVentas = filtroVentas.value === 'todos'
            || (filtroVentas.value === 'sin_ventas' && Number(producto.ventas) === 0)
            || (filtroVentas.value === 'con_ventas' && Number(producto.ventas) > 0);
        const coincideBusqueda = termino === '' || producto.nombre.toLocaleLowerCase('es').includes(termino);

        return coincideVentas && coincideBusqueda;
    });
});

const totalPaginas = computed(() => Math.max(1, Math.ceil(productosFiltrados.value.length / porPagina)));
const productosPagina = computed(() => productosFiltrados.value.slice((pagina.value - 1) * porPagina, pagina.value * porPagina));
const seleccionablesFiltrados = computed(() => productosFiltrados.value.filter((producto) => producto.estado !== 'disabled'));
const todosSeleccionados = computed(() => seleccionablesFiltrados.value.length > 0
    && seleccionablesFiltrados.value.every((producto) => form.ids.includes(producto.id)));

watch([filtroVentas, busqueda], () => { pagina.value = 1; });
watch(totalPaginas, (total) => { if (pagina.value > total) pagina.value = total; });

const alternarTodos = () => {
    const idsFiltrados = seleccionablesFiltrados.value.map((producto) => producto.id);

    if (todosSeleccionados.value) {
        form.ids = form.ids.filter((id) => !idsFiltrados.includes(id));
        return;
    }

    form.ids = [...new Set([...form.ids, ...idsFiltrados])];
};

const limpiar = () => {
    filtroVentas.value = 'sin_ventas';
    busqueda.value = '';
    form.ids = [];
};

const desactivarSeleccionados = async () => {
    if (!form.ids.length) {
        await Swal.fire({ title: 'Selecciona productos', text: 'Marca al menos un producto para desactivarlo.', icon: 'info' });
        return;
    }

    const confirmacion = await Swal.fire({
        title: `¿Desactivar ${form.ids.length} producto(s)?`,
        text: 'Dejarán de mostrarse en la tienda, pero no serán eliminados de Jumpseller.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, desactivar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#dc2626',
        reverseButtons: true,
    });

    if (!confirmacion.isConfirmed) return;

    form.patch(route('productos-jumpseller.desactivar'), {
        preserveScroll: true,
        onStart: () => Swal.fire({ title: 'Desactivando productos…', allowOutsideClick: false, didOpen: () => Swal.showLoading() }),
        onSuccess: () => {
            form.ids = [];
            Swal.fire({ title: props.mensaje || 'Productos procesados', icon: props.tipo || 'success', timer: 2400, showConfirmButton: false });
        },
        onError: (errores) => Swal.fire({ title: 'No se pudieron desactivar', text: Object.values(errores).join('\n'), icon: 'error' }),
    });
};

const estadoTexto = (estado) => ({ available: 'Disponible', 'not-available': 'No disponible', disabled: 'Desactivado' }[estado] ?? estado);
const estadoClase = (estado) => ({ available: 'bg-green-100 text-green-800', 'not-available': 'bg-amber-100 text-amber-800', disabled: 'bg-gray-200 text-gray-700' }[estado] ?? 'bg-gray-100 text-gray-700');
const precio = (valor) => valor === null || valor === undefined || valor === ''
    ? 'Sin precio'
    : new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', maximumFractionDigits: 0 }).format(Number(valor));
</script>

<template>
    <Head title="Actividad de productos Jumpseller" />

    <LayoutPageHeader>
        <template #titulo-pagina>
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">📦 Actividad de productos Jumpseller</h2>
                <p class="mt-1 text-sm font-normal text-gray-500">Identifica productos sin ventas y desactívalos sin eliminarlos de la tienda.</p>
            </div>
        </template>

        <template #contenido-pagina>
            <div class="space-y-6">
                <div v-if="error" class="rounded-2xl border border-red-200 bg-red-50 p-5 text-red-800">
                    <p class="font-black"><i class="fa-solid fa-circle-exclamation mr-2"></i>No se pudo cargar Jumpseller</p>
                    <p class="mt-1 text-sm">{{ error }}</p>
                </div>

                <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article class="rounded-xl border border-gray-100 bg-white p-5 shadow"><p class="text-sm text-gray-500">Productos consultados</p><p class="mt-1 text-2xl font-black text-gray-900">{{ resumen.total }}</p></article>
                    <article class="rounded-xl border border-red-100 bg-red-50 p-5"><p class="text-sm font-semibold text-red-700">Nunca vendidos</p><p class="mt-1 text-2xl font-black text-red-900">{{ resumen.sin_ventas }}</p></article>
                    <article class="rounded-xl border border-green-100 bg-green-50 p-5"><p class="text-sm font-semibold text-green-700">Con ventas</p><p class="mt-1 text-2xl font-black text-green-900">{{ resumen.con_ventas }}</p></article>
                    <article class="rounded-xl border border-gray-200 bg-gray-100 p-5"><p class="text-sm font-semibold text-gray-600">Ya desactivados</p><p class="mt-1 text-2xl font-black text-gray-900">{{ resumen.desactivados }}</p></article>
                </section>

                <SectionCard title="Filtrar productos" description="Consulta productos nunca vendidos, productos con ventas o el catálogo completo." icon="fa-solid fa-filter text-red-500">
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <div class="xl:col-span-2">
                            <label for="buscar-producto-jumpseller" class="block text-sm font-bold text-gray-700">Buscar producto</label>
                            <TextInput id="buscar-producto-jumpseller" v-model="busqueda" class="mt-1 block w-full" placeholder="Nombre del juego..." />
                        </div>
                        <FormSelect id="filtro-ventas-jumpseller" v-model="filtroVentas" label="Historial de ventas" icon="fa-solid fa-chart-line">
                            <option value="sin_ventas">Nunca vendidos</option>
                            <option value="con_ventas">Con ventas</option>
                            <option value="todos">Todos</option>
                        </FormSelect>
                        <div class="flex items-end">
                            <SecondaryButton type="button" class="w-full justify-center" @click="limpiar"><i class="fa-solid fa-eraser mr-2"></i>Restablecer</SecondaryButton>
                        </div>
                    </div>
                </SectionCard>

                <SectionCard title="Productos de Jumpseller" :description="`${productosFiltrados.length} producto(s) coinciden con el filtro. Los desactivados se conservan como referencia.`" icon="fa-solid fa-store text-purple-500">
                    <template #actions>
                        <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                            <PrimaryButton v-if="seleccionablesFiltrados.length" type="button" class="w-full justify-center sm:w-auto" @click="alternarTodos">
                                <i class="fa-solid fa-check-double mr-2"></i>{{ todosSeleccionados ? 'Desmarcar visibles' : 'Marcar visibles' }}
                            </PrimaryButton>
                            <DangerButton type="button" class="w-full justify-center sm:w-auto" :disabled="form.processing || !form.ids.length" @click="desactivarSeleccionados">
                                <i class="fa-solid fa-eye-slash"></i>Desactivar seleccionados ({{ form.ids.length }})
                            </DangerButton>
                        </div>
                    </template>

                    <div class="overflow-x-auto rounded-xl border border-gray-200">
                        <table class="min-w-[850px] w-full text-sm">
                            <thead class="bg-gray-100 text-left text-xs uppercase tracking-wide text-gray-600">
                                <tr><th class="w-14 px-4 py-3 text-center">Elegir</th><th class="px-4 py-3">Producto</th><th class="px-4 py-3">Ventas</th><th class="px-4 py-3">Estado Jumpseller</th><th class="px-4 py-3">Precio</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="producto in productosPagina" :key="producto.id" class="hover:bg-gray-50" :class="producto.estado === 'disabled' ? 'opacity-60' : ''">
                                    <td class="px-4 py-3 text-center"><Checkbox v-model:checked="form.ids" :value="producto.id" :disabled="producto.estado === 'disabled'" /></td>
                                    <td class="px-4 py-3"><div class="flex min-w-[320px] items-center gap-3"><img v-if="producto.imagen" :src="producto.imagen" :alt="producto.nombre" class="h-14 w-14 rounded-xl border border-gray-100 object-cover" /><div v-else class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-500"><i class="fa-solid fa-gamepad"></i></div><div><p class="font-black text-gray-900">{{ producto.nombre }}</p><p class="text-xs text-gray-400">Jumpseller #{{ producto.id }}</p></div></div></td>
                                    <td class="px-4 py-3"><span class="inline-flex rounded-lg px-3 py-1.5 font-black" :class="producto.ventas ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'">{{ producto.ventas }}</span><p class="mt-1 text-xs text-gray-400">{{ producto.ventas === 1 ? 'venta histórica' : 'ventas históricas' }}</p></td>
                                    <td class="px-4 py-3"><span class="inline-flex rounded-lg px-3 py-1.5 text-xs font-black" :class="estadoClase(producto.estado)">{{ estadoTexto(producto.estado) }}</span></td>
                                    <td class="px-4 py-3 font-bold text-gray-900">{{ precio(producto.precio) }}</td>
                                </tr>
                                <tr v-if="!productosPagina.length"><td colspan="5" class="px-6 py-16 text-center text-gray-500"><i class="fa-solid fa-box-open mb-3 block text-4xl text-gray-300"></i><p class="font-bold text-gray-700">No hay productos con este filtro</p><p class="mt-1 text-sm">Cambia el historial de ventas o limpia la búsqueda.</p></td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="totalPaginas > 1" class="mt-4 flex flex-col items-center justify-between gap-3 sm:flex-row">
                        <p class="text-sm text-gray-500">Página {{ pagina }} de {{ totalPaginas }} · {{ productosFiltrados.length }} resultados</p>
                        <div class="flex gap-2"><SecondaryButton type="button" :disabled="pagina === 1" @click="pagina--"><i class="fa-solid fa-chevron-left mr-2"></i>Anterior</SecondaryButton><SecondaryButton type="button" :disabled="pagina === totalPaginas" @click="pagina++">Siguiente<i class="fa-solid fa-chevron-right ml-2"></i></SecondaryButton></div>
                    </div>
                </SectionCard>
            </div>
        </template>
    </LayoutPageHeader>
</template>
