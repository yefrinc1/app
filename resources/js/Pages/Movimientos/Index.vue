<script setup>
import { computed, reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Bar, Doughnut, Line } from 'vue-chartjs';
import { ArcElement, BarElement, CategoryScale, Chart as ChartJS, Legend, LineElement, LinearScale, PointElement, Tooltip } from 'chart.js';
import Swal from 'sweetalert2';
import Modal from '@/Components/Modal.vue';
import LayoutPageHeader from '@/Layouts/LayoutPageHeader.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import TextInput from '@/Components/TextInput.vue';
import FormTextarea from '@/Pages/Pedidos/Components/FormTextarea.vue';
import FormSelect from '@/Pages/Pedidos/Components/FormSelect.vue';
import Pagination from '@/Pages/Pedidos/Components/Pagination.vue';
import SectionCard from '@/Pages/Pedidos/Components/SectionCard.vue';
import { claseBadgeMonedaMadre, monedaMadreDe } from '@/Utils/monedaMadre';

ChartJS.register(ArcElement, BarElement, CategoryScale, Legend, LineElement, LinearScale, PointElement, Tooltip);

const props = defineProps({
    movimientos: Object,
    filtros: Object,
    resumen: Object,
    comparacion: Object,
    graficos: Object,
    periodo: Object,
    descripciones: Object,
});

const filtrosForm = reactive({
    periodo: props.filtros.periodo ?? '30',
    desde: props.filtros.desde ?? '',
    hasta: props.filtros.hasta ?? '',
    tipo: props.filtros.tipo ?? '',
    buscar: props.filtros.buscar ?? '',
    incluir_ventas: props.filtros.incluir_ventas ? '1' : '0',
});
const modalAbierto = ref(false);
const editando = ref(false);
const form = useForm({ id: null, tipo: '', descripcion: '', valor: '', observaciones: '', cargar_saldo_madres: false, cargas_madres: [] });
const busquedaMadre = ref('');
const madresEncontradas = ref([]);
const buscandoMadres = ref(false);
const madresConsultadas = ref(false);
const mostrarOpcionesMadres = ref(false);
let temporizadorMadres;
const descripcionesPorTipo = (tipo) => [...(props.descripciones?.[tipo] ?? [])];
const descripcionesDisponibles = computed(() => {
    const opciones = descripcionesPorTipo(form.tipo);
    if (editando.value && form.descripcion && !opciones.includes(form.descripcion)) opciones.push(form.descripcion);
    return opciones;
});
const esCargaMadres = computed(() => !editando.value && form.tipo === 'Egreso' && form.descripcion === 'Compra' && form.cargar_saldo_madres);
const totalesCargaMoneda = computed(() => form.cargas_madres.reduce((totales, carga) => {
    const monedaSaldo = carga.moneda_saldo || 'USD';
    totales[monedaSaldo] = (totales[monedaSaldo] || 0) + Number(carga.saldo_moneda || 0);
    return totales;
}, {}));
const resumenTotalesMoneda = computed(() => Object.entries(totalesCargaMoneda.value)
    .map(([monedaSaldo, total]) => `${Number(total.toFixed(2))} ${monedaSaldo}`)
    .join(' + '));
const totalCargaCop = computed(() => form.cargas_madres.reduce((total, carga) => total + Number(carga.saldo_cop || 0), 0));
const observacionCargaMadres = computed(() => {
    const cantidad = form.cargas_madres.length;
    if (!cantidad) return 'Agrega las madres y sus saldos para generar la descripción.';
    if (cantidad === 1) {
        const carga = form.cargas_madres[0];
        return `Compra saldo madre #${carga.madre_id} · ${Number(carga.saldo_moneda || 0)} ${carga.moneda_saldo || 'USD'} · ${moneda(carga.saldo_cop)}`;
    }
    return `Compra saldo ${cantidad} madres · ${resumenTotalesMoneda.value} · ${moneda(totalCargaCop.value)}`;
});
const limpiarCargaMadres = () => {
    form.cargar_saldo_madres = false;
    form.cargas_madres = [];
    busquedaMadre.value = '';
    madresEncontradas.value = [];
    madresConsultadas.value = false;
    mostrarOpcionesMadres.value = false;
};
const cambiarTipoFormulario = () => {
    if (!descripcionesPorTipo(form.tipo).includes(form.descripcion)) {
        form.descripcion = '';
    }
    limpiarCargaMadres();
};
const cambiarDescripcionFormulario = () => {
    if (form.tipo !== 'Egreso' || form.descripcion !== 'Compra') limpiarCargaMadres();
};
const consultarMadresDisponibles = async (termino = '') => {
    mostrarOpcionesMadres.value = true;
    buscandoMadres.value = true;
    try {
        const { data } = await axios.get(route('movimientos.madres.buscar'), { params: termino ? { q: termino } : {} });
        const seleccionadas = new Set(form.cargas_madres.map((carga) => Number(carga.madre_id)));
        madresEncontradas.value = data.filter((madre) => !seleccionadas.has(Number(madre.id)));
    } catch (_) {
        madresEncontradas.value = [];
    } finally {
        buscandoMadres.value = false;
        madresConsultadas.value = true;
    }
};
const cambiarCargaSaldoMadres = () => {
    if (!form.cargar_saldo_madres) {
        limpiarCargaMadres();
        return;
    }
    consultarMadresDisponibles();
};
const buscarMadres = () => {
    clearTimeout(temporizadorMadres);
    const termino = busquedaMadre.value.trim();
    if (!termino) {
        consultarMadresDisponibles();
        return;
    }
    if (termino.length < 2) {
        madresEncontradas.value = [];
        return;
    }
    temporizadorMadres = setTimeout(async () => {
        await consultarMadresDisponibles(termino);
    }, 300);
};
const agregarMadre = (madre) => {
    if (form.cargas_madres.some((carga) => Number(carga.madre_id) === Number(madre.id))) return;
    form.cargas_madres.push({ madre_id: madre.id, correo: madre.correo, moneda_saldo: madre.moneda_saldo || 'USD', saldo_actual_moneda: madre.saldo_usd, saldo_actual_cop: madre.saldo_cop, saldo_moneda: '', saldo_cop: '' });
    busquedaMadre.value = '';
    madresEncontradas.value = madresEncontradas.value.filter((opcion) => Number(opcion.id) !== Number(madre.id));
};
const quitarMadre = (indice) => form.cargas_madres.splice(indice, 1);

const params = () => Object.fromEntries(Object.entries(filtrosForm).filter(([, valor]) => valor !== '' && valor !== null));
let temporizador;
const consultar = (inmediato = false) => {
    clearTimeout(temporizador);
    temporizador = setTimeout(() => router.get(route('movimientos.index'), params(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    }), inmediato ? 0 : 350);
};
const limpiar = () => {
    Object.assign(filtrosForm, { periodo: '30', desde: '', hasta: '', tipo: '', buscar: '', incluir_ventas: '0' });
    consultar(true);
};
const cambiarVentas = (incluir) => {
    filtrosForm.incluir_ventas = incluir ? '1' : '0';
    consultar(true);
};
const abrirCrear = () => {
    editando.value = false;
    form.reset();
    form.clearErrors();
    busquedaMadre.value = '';
    madresEncontradas.value = [];
    madresConsultadas.value = false;
    mostrarOpcionesMadres.value = false;
    modalAbierto.value = true;
};
const abrirEditar = (movimiento) => {
    editando.value = true;
    form.clearErrors();
    Object.assign(form, {
        id: movimiento.id,
        tipo: movimiento.tipo,
        descripcion: movimiento.descripcion,
        valor: movimiento.valor,
        observaciones: movimiento.observaciones ?? '',
        cargar_saldo_madres: false,
        cargas_madres: [],
    });
    modalAbierto.value = true;
};
const cerrarModal = () => {
    modalAbierto.value = false;
    form.reset();
    form.clearErrors();
    busquedaMadre.value = '';
    madresEncontradas.value = [];
    madresConsultadas.value = false;
    mostrarOpcionesMadres.value = false;
};
const guardar = () => {
    if (esCargaMadres.value) {
        form.valor = totalCargaCop.value;
    }
    const opciones = {
        preserveScroll: true,
        onSuccess: () => {
            cerrarModal();
            Swal.fire({ title: editando.value ? 'Movimiento actualizado' : 'Movimiento creado', icon: 'success', timer: 1500, showConfirmButton: false });
        },
    };
    editando.value ? form.put(route('movimientos.update', form.id), opciones) : form.post(route('movimientos.store'), opciones);
};
const eliminar = async (movimiento) => {
    const confirmacion = await Swal.fire({
        title: '¿Eliminar movimiento?',
        text: `${movimiento.tipo}: ${movimiento.descripcion}`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#dc2626',
        reverseButtons: true,
    });
    if (!confirmacion.isConfirmed) return;
    router.delete(route('movimientos.destroy', movimiento.id), {
        preserveScroll: true,
        onSuccess: () => Swal.fire({ title: 'Movimiento eliminado', icon: 'success', timer: 1300, showConfirmButton: false }),
    });
};

const moneda = (valor) => new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', maximumFractionDigits: 0 }).format(Number(valor || 0));
const fecha = (valor) => valor ? new Date(valor).toLocaleDateString('es-CO', { dateStyle: 'medium' }) : '';
const claseTipo = (tipo) => ({ Ingreso: 'bg-green-100 text-green-800', Egreso: 'bg-red-100 text-red-800', 'Retiro Utilidades': 'bg-amber-100 text-amber-800' }[tipo] ?? 'bg-gray-100 text-gray-800');
const iconoTipo = (tipo) => ({ Ingreso: 'fa-arrow-trend-up', Egreso: 'fa-arrow-trend-down', 'Retiro Utilidades': 'fa-money-bill-transfer' }[tipo] ?? 'fa-circle-info');
const esCargaSaldoRegistrada = (movimiento) => movimiento.tipo === 'Egreso' && (String(movimiento.descripcion).startsWith('Compra saldo ') || (movimiento.descripcion === 'Compra' && String(movimiento.observaciones || '').startsWith('Compra saldo ')));
const textoVariacion = (valor) => `${valor > 0 ? '+' : ''}${valor}%`;
const claseVariacion = (valor, inverso = false) => {
    const favorable = inverso ? valor <= 0 : valor >= 0;
    return favorable ? 'text-green-700' : 'text-red-700';
};

const evolucionData = computed(() => ({
    labels: props.graficos.evolucion.map((item) => item.periodo),
    datasets: [
        { label: 'Ingresos', data: props.graficos.evolucion.map((item) => item.ingresos), borderColor: '#16a34a', backgroundColor: '#16a34a', tension: .3 },
        { label: 'Egresos', data: props.graficos.evolucion.map((item) => item.egresos), borderColor: '#dc2626', backgroundColor: '#dc2626', tension: .3 },
        { label: 'Retiros', data: props.graficos.evolucion.map((item) => item.retiros), borderColor: '#f59e0b', backgroundColor: '#f59e0b', tension: .3 },
    ],
}));
const tiposData = computed(() => ({
    labels: ['Ingresos', 'Egresos', 'Retiros'],
    datasets: [{ data: [props.graficos.tipos.ingresos, props.graficos.tipos.egresos, props.graficos.tipos.retiros], backgroundColor: ['#16a34a', '#dc2626', '#f59e0b'] }],
}));
const conceptosData = computed(() => ({
    labels: props.graficos.conceptos.map((item) => item.descripcion),
    datasets: [{ label: 'Total', data: props.graficos.conceptos.map((item) => item.total), backgroundColor: '#dc2626', borderRadius: 6 }],
}));
const opcionesDinero = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { position: 'bottom' } },
    scales: { y: { beginAtZero: true, ticks: { callback: (valor) => `$${Number(valor).toLocaleString('es-CO')}` } } },
};
const opcionesDineroHorizontal = {
    responsive: true,
    maintainAspectRatio: false,
    indexAxis: 'y',
    plugins: { legend: { display: false } },
    scales: { x: { beginAtZero: true, ticks: { callback: (valor) => `$${Number(valor).toLocaleString('es-CO')}` } } },
};
const opcionesDona = { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } };
</script>

<template>
    <Head title="Movimientos financieros" />
    <LayoutPageHeader>
        <template #titulo-pagina>
            <div>
                <h2 class="text-xl font-semibold leading-tight text-gray-800">🔄 Movimientos financieros</h2>
                <p class="mt-1 text-sm font-normal text-gray-500">Controla el flujo de dinero y compara ingresos, egresos y retiros.</p>
            </div>
        </template>

        <template #contenido-pagina>
            <div class="space-y-6">
                <section class="rounded-2xl border border-red-100 bg-gradient-to-r from-white via-red-50 to-amber-50 p-4 shadow-sm sm:p-5">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-sm font-black text-gray-900"><i class="fa-solid fa-chart-line mr-2 text-red-600"></i>Incluir ingresos de ventas</p>
                            <p class="mt-1 text-xs text-gray-600">Define si los indicadores y gráficas deben sumar las ventas activas del período seleccionado.</p>
                        </div>
                        <div class="grid grid-cols-2 rounded-xl border border-red-200 bg-white p-1 shadow-sm">
                            <button type="button" class="rounded-lg px-4 py-2.5 text-sm font-black transition" :class="filtrosForm.incluir_ventas === '0' ? 'bg-gray-900 text-white shadow' : 'text-gray-600 hover:bg-gray-100'" @click="cambiarVentas(false)"><i class="fa-solid fa-minus mr-2"></i>Sin ventas</button>
                            <button type="button" class="rounded-lg px-4 py-2.5 text-sm font-black transition" :class="filtrosForm.incluir_ventas === '1' ? 'bg-red-600 text-white shadow' : 'text-gray-600 hover:bg-red-50'" @click="cambiarVentas(true)"><i class="fa-solid fa-plus mr-2"></i>Con ventas</button>
                        </div>
                    </div>
                    <div v-if="filtrosForm.incluir_ventas === '1'" class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900">
                        <i class="fa-solid fa-circle-check text-green-600"></i><b>{{ resumen.cantidad_ventas }} ventas activas incluidas:</b><span>{{ moneda(resumen.ventas) }}</span>
                    </div>
                </section>

                <SectionCard title="Filtros financieros" description="Analiza un período o encuentra un movimiento específico." icon="fa-solid fa-filter text-red-500">
                    <template #actions><PrimaryButton type="button" class="w-full justify-center sm:w-auto" @click="abrirCrear"><i class="fa-solid fa-plus mr-2"></i>Nuevo movimiento</PrimaryButton></template>
                    <form class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="consultar(true)">
                        <FormSelect id="periodo-movimientos" v-model="filtrosForm.periodo" label="Período" icon="fa-solid fa-calendar-days" @change="consultar(true)">
                            <option value="7">Últimos 7 días</option><option value="30">Últimos 30 días</option><option value="90">Últimos 90 días</option><option value="180">Últimos 180 días</option><option value="365">Último año</option><option value="todo">Todo el historial</option><option value="personalizado">Rango personalizado</option>
                        </FormSelect>
                        <div v-if="filtrosForm.periodo === 'personalizado'"><InputLabel for="movimientos-desde" value="Desde" /><TextInput id="movimientos-desde" v-model="filtrosForm.desde" type="date" class="mt-1 block w-full" @change="consultar(true)" /></div>
                        <div v-if="filtrosForm.periodo === 'personalizado'"><InputLabel for="movimientos-hasta" value="Hasta" /><TextInput id="movimientos-hasta" v-model="filtrosForm.hasta" type="date" class="mt-1 block w-full" @change="consultar(true)" /></div>
                        <FormSelect id="tipo-movimiento" v-model="filtrosForm.tipo" label="Tipo" icon="fa-solid fa-right-left" @change="consultar(true)"><option value="">Todos los tipos</option><option value="Ingreso">Ingreso</option><option value="Egreso">Egreso</option><option value="Retiro Utilidades">Retiro de utilidades</option></FormSelect>
                        <div><InputLabel for="buscar-movimiento" value="Descripción u observación" /><TextInput id="buscar-movimiento" v-model="filtrosForm.buscar" class="mt-1 block w-full" placeholder="Buscar movimiento..." @input="consultar()" /></div>
                        <div class="flex flex-col gap-3 sm:flex-row lg:col-span-4"><PrimaryButton type="submit" class="w-full justify-center sm:w-auto"><i class="fa-solid fa-magnifying-glass mr-2"></i>Consultar</PrimaryButton><SecondaryButton type="button" class="w-full justify-center sm:w-auto" @click="limpiar"><i class="fa-solid fa-eraser mr-2"></i>Limpiar</SecondaryButton></div>
                    </form>
                </SectionCard>

                <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                    <article class="rounded-xl border border-green-100 bg-green-50 p-5"><p class="text-sm font-semibold text-green-700">Ingresos</p><p class="mt-1 text-2xl font-black text-green-900">{{ moneda(resumen.ingresos) }}</p><p v-if="filtrosForm.incluir_ventas === '1'" class="mt-1 text-xs text-green-700">Movimientos {{ moneda(resumen.ingresos_manuales) }} + ventas {{ moneda(resumen.ventas) }}</p><p v-if="comparacion.disponible" class="mt-1 text-xs font-bold" :class="claseVariacion(comparacion.ingresos)">{{ textoVariacion(comparacion.ingresos) }} vs. período anterior</p></article>
                    <article class="rounded-xl border border-red-100 bg-red-50 p-5"><p class="text-sm font-semibold text-red-700">Egresos</p><p class="mt-1 text-2xl font-black text-red-900">{{ moneda(resumen.egresos) }}</p><p v-if="comparacion.disponible" class="mt-1 text-xs font-bold" :class="claseVariacion(comparacion.egresos, true)">{{ textoVariacion(comparacion.egresos) }} vs. período anterior</p></article>
                    <article class="rounded-xl border border-amber-100 bg-amber-50 p-5"><p class="text-sm font-semibold text-amber-700">Retiros</p><p class="mt-1 text-2xl font-black text-amber-900">{{ moneda(resumen.retiros) }}</p><p class="mt-1 text-xs text-amber-600">Utilidades retiradas</p></article>
                    <article class="rounded-xl border border-blue-100 bg-blue-50 p-5"><p class="text-sm font-semibold text-blue-700">Balance operativo</p><p class="mt-1 text-2xl font-black" :class="resumen.balance_operativo >= 0 ? 'text-blue-900' : 'text-red-700'">{{ moneda(resumen.balance_operativo) }}</p><p v-if="comparacion.disponible" class="mt-1 text-xs font-bold" :class="claseVariacion(comparacion.balance)">{{ textoVariacion(comparacion.balance) }} vs. período anterior</p></article>
                    <article class="rounded-xl border p-5" :class="resumen.saldo_neto >= 0 ? 'border-purple-100 bg-purple-50' : 'border-red-100 bg-red-50'"><p class="text-sm font-semibold" :class="resumen.saldo_neto >= 0 ? 'text-purple-700' : 'text-red-700'">Saldo después de retiros</p><p class="mt-1 text-2xl font-black" :class="resumen.saldo_neto >= 0 ? 'text-purple-900' : 'text-red-900'">{{ moneda(resumen.saldo_neto) }}</p><p class="mt-1 text-xs opacity-70">{{ resumen.movimientos }} movimientos</p></article>
                </section>

                <section class="rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm text-blue-900"><i class="fa-solid fa-circle-info mr-2"></i><b>Balance operativo</b> = ingresos − egresos. <span v-if="filtrosForm.incluir_ventas === '1'">Los ingresos incluyen las ventas activas realizadas en el período.</span> <b>Saldo después de retiros</b> también descuenta los retiros de utilidades.</section>

                <section class="grid gap-5 xl:grid-cols-2">
                    <SectionCard title="Evolución del flujo" description="Comportamiento de ingresos, egresos y retiros durante el período." icon="fa-solid fa-chart-line text-red-500" class="xl:col-span-2"><div class="h-80"><Line :data="evolucionData" :options="opcionesDinero" /></div></SectionCard>
                    <SectionCard title="Distribución del dinero" description="Participación monetaria de cada tipo de movimiento." icon="fa-solid fa-chart-pie text-amber-500"><div class="mx-auto h-72 max-w-md"><Doughnut :data="tiposData" :options="opcionesDona" /></div></SectionCard>
                    <SectionCard title="Principales conceptos de salida" description="Egresos y retiros agrupados por descripción." icon="fa-solid fa-ranking-star text-red-500"><div class="h-72"><Bar :data="conceptosData" :options="opcionesDineroHorizontal" /></div></SectionCard>
                </section>

                <SectionCard title="Registro de movimientos" :description="`${movimientos.total} movimientos coinciden con los filtros.`" icon="fa-solid fa-list text-red-500">
                    <div class="overflow-x-auto rounded-xl border border-gray-200">
                        <table class="min-w-[1000px] w-full text-sm">
                            <thead class="bg-gray-100 text-left text-xs uppercase tracking-wide text-gray-600"><tr><th class="px-4 py-3">Movimiento</th><th class="px-4 py-3">Valor</th><th class="px-4 py-3">Observaciones</th><th class="px-4 py-3">Fecha</th><th class="px-4 py-3 text-right">Acciones</th></tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="movimiento in movimientos.data" :key="movimiento.id" class="hover:bg-gray-50">
                                    <td class="px-4 py-3"><div class="min-w-[240px]"><span :class="claseTipo(movimiento.tipo)" class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-bold"><i :class="iconoTipo(movimiento.tipo)" class="fa-solid"></i>{{ movimiento.tipo }}</span><p class="mt-2 font-semibold text-gray-900">{{ movimiento.descripcion }}</p></div></td>
                                    <td class="px-4 py-3 text-base font-black" :class="movimiento.tipo === 'Ingreso' ? 'text-green-700' : movimiento.tipo === 'Egreso' ? 'text-red-700' : 'text-amber-700'">{{ moneda(movimiento.valor) }}</td>
                                    <td class="px-4 py-3"><p class="max-w-sm whitespace-normal text-gray-600">{{ movimiento.observaciones || 'Sin observaciones' }}</p></td>
                                    <td class="px-4 py-3"><span class="whitespace-nowrap rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700"><i class="fa-regular fa-calendar mr-1"></i>{{ fecha(movimiento.created_at) }}</span></td>
                                    <td class="px-4 py-3"><div v-if="!esCargaSaldoRegistrada(movimiento)" class="flex justify-end gap-2"><SecondaryButton type="button" class="h-9 w-9 justify-center !p-0" aria-label="Editar" @click="abrirEditar(movimiento)"><i class="fa-solid fa-pen"></i></SecondaryButton><DangerButton type="button" class="h-9 w-9 justify-center !p-0" aria-label="Eliminar" @click="eliminar(movimiento)"><i class="fa-solid fa-trash"></i></DangerButton></div><span v-else class="flex justify-end text-xs font-bold text-amber-700" title="Actualizó saldos de madres"><i class="fa-solid fa-lock mr-1"></i>Automático</span></td>
                                </tr>
                                <tr v-if="movimientos.data.length === 0"><td colspan="5" class="px-6 py-16 text-center text-gray-500"><i class="fa-solid fa-receipt mb-3 block text-4xl text-gray-300"></i><p class="font-bold text-gray-700">No hay movimientos en este período</p><p class="mt-1 text-sm">Prueba otro filtro o registra un movimiento.</p></td></tr>
                            </tbody>
                        </table>
                    </div>
                    <Pagination :links="movimientos.links" />
                </SectionCard>
            </div>

            <Modal :show="modalAbierto" @close="cerrarModal">
                <form class="p-6" @submit.prevent="guardar">
                    <div><p class="text-xs font-bold uppercase tracking-wide text-red-600">Finanzas</p><h2 class="mt-1 text-xl font-black text-gray-900">{{ editando ? 'Editar movimiento' : 'Nuevo movimiento' }}</h2></div>
                    <div class="mt-6"><InputLabel for="movimiento-tipo" value="Tipo" /><select id="movimiento-tipo" v-model="form.tipo" class="mt-1 block w-full rounded-xl border-gray-300 shadow-sm focus:border-red-500 focus:ring-red-500" @change="cambiarTipoFormulario"><option value="">Selecciona un tipo</option><option value="Ingreso">Ingreso</option><option value="Egreso">Egreso</option><option value="Retiro Utilidades">Retiro de utilidades</option></select><InputError class="mt-2" :message="form.errors.tipo" /></div>
                    <div class="mt-5">
                        <FormSelect id="movimiento-descripcion" v-model="form.descripcion" label="Descripción" :error="form.errors.descripcion" :disabled="!form.tipo" required @change="cambiarDescripcionFormulario">
                            <option value="">{{ form.tipo ? 'Selecciona una descripción' : 'Primero selecciona el tipo' }}</option>
                            <option v-for="descripcion in descripcionesDisponibles" :key="descripcion" :value="descripcion">{{ descripcion }}</option>
                        </FormSelect>
                    </div>
                    <div v-if="!editando && form.tipo === 'Egreso' && form.descripcion === 'Compra'" class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4">
                        <label class="flex cursor-pointer items-start gap-3">
                            <input v-model="form.cargar_saldo_madres" type="checkbox" class="mt-1 rounded border-amber-400 text-red-600 focus:ring-red-500" @change="cambiarCargaSaldoMadres" />
                            <span><span class="block font-black text-amber-950">Cargar esta compra como saldo a madres</span><span class="mt-1 block text-sm text-amber-800">El egreso y los saldos COP/USD o COP/TRY de las madres se actualizarán al guardar.</span></span>
                        </label>
                    </div>

                    <div v-if="esCargaMadres" class="mt-5 space-y-4 rounded-2xl border border-red-100 bg-red-50/40 p-4">
                        <div>
                            <InputLabel for="buscar-madre-movimiento" value="Agregar madres" />
                            <div class="relative">
                                <TextInput id="buscar-madre-movimiento" v-model="busquedaMadre" class="mt-1 block w-full" autocomplete="off" placeholder="Filtra madres con hijos sin juego..." @input="buscarMadres" @focus="!busquedaMadre && consultarMadresDisponibles()" />
                                <div v-if="buscandoMadres" class="absolute right-3 top-3 text-gray-400"><i class="fa-solid fa-spinner fa-spin"></i></div>
                                <div v-if="mostrarOpcionesMadres && madresEncontradas.length" class="absolute z-30 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border bg-white p-1 shadow-xl">
                                    <div class="sticky top-0 flex items-center justify-between gap-3 bg-white px-3 py-2">
                                        <p class="text-xs font-black uppercase tracking-wide text-gray-400">Madres con hijos sin juego</p>
                                        <button type="button" class="rounded-lg px-2 py-1 text-xs font-bold text-gray-500 hover:bg-gray-100 hover:text-gray-800" @click="mostrarOpcionesMadres = false"><i class="fa-solid fa-xmark mr-1"></i>Cerrar</button>
                                    </div>
                                    <button v-for="madre in madresEncontradas" :key="madre.id" type="button" class="flex w-full items-center justify-between gap-3 rounded-lg p-3 text-left hover:bg-red-50" @click="agregarMadre(madre)">
                                        <span>
                                            <span class="block font-bold text-gray-900">#{{ madre.id }} · {{ madre.correo }}</span>
                                            <span class="mt-1 block text-xs text-gray-500">Saldo actual: {{ madre.saldo_usd }} {{ monedaMadreDe(madre.moneda_saldo) }} · {{ moneda(madre.saldo_cop) }}</span>
                                            <span class="mt-1 block text-xs font-semibold text-amber-700">{{ madre.hijos_sin_juego }} {{ madre.hijos_sin_juego === 1 ? 'hijo sin juego' : 'hijos sin juego' }}</span>
                                        </span>
                                        <i class="fa-solid fa-plus text-red-600"></i>
                                    </button>
                                </div>
                            </div>
                            <p v-if="mostrarOpcionesMadres && madresConsultadas && !buscandoMadres && !madresEncontradas.length && busquedaMadre.trim().length !== 1" class="mt-2 rounded-xl border border-dashed border-amber-300 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900">
                                <i class="fa-solid fa-circle-info mr-2 text-amber-600"></i>
                                <template v-if="busquedaMadre.trim().length >= 2">No hay madres con hijos sin juego para ese correo.</template>
                                <template v-else-if="form.cargas_madres.length">Ya agregaste todas las madres con hijos pendientes.</template>
                                <template v-else>No hay madres con hijos sin juego para seleccionar.</template>
                            </p>
                            <p v-else-if="mostrarOpcionesMadres && busquedaMadre.trim().length === 1" class="mt-2 text-xs font-semibold text-gray-500">Escribe al menos 2 caracteres para filtrar.</p>
                        </div>

                        <div v-if="form.cargas_madres.length" class="space-y-3">
                            <article v-for="(carga, indice) in form.cargas_madres" :key="carga.madre_id" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="flex flex-wrap items-center gap-2 font-black text-gray-900">
                                            #{{ carga.madre_id }} · {{ carga.correo }}
                                            <span class="rounded-lg px-2 py-0.5 text-xs font-bold shadow-sm" :class="claseBadgeMonedaMadre(carga.moneda_saldo)">{{ monedaMadreDe(carga.moneda_saldo) }}</span>
                                        </p>
                                        <p class="mt-1 text-xs text-gray-500">Actual: {{ carga.saldo_actual_moneda }} {{ monedaMadreDe(carga.moneda_saldo) }} · {{ moneda(carga.saldo_actual_cop) }}</p>
                                    </div>
                                    <button type="button" class="flex h-8 w-8 items-center justify-center rounded-lg bg-red-50 text-red-600 hover:bg-red-100" title="Quitar madre" @click="quitarMadre(indice)"><i class="fa-solid fa-xmark"></i></button>
                                </div>
                                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                    <div><InputLabel :for="`carga-moneda-${indice}`" :value="`Saldo a cargar (${carga.moneda_saldo})`" /><TextInput :id="`carga-moneda-${indice}`" v-model="carga.saldo_moneda" type="number" min="0.01" step="0.01" class="mt-1 block w-full" placeholder="0.00" /><InputError class="mt-1" :message="form.errors[`cargas_madres.${indice}.saldo_moneda`]" /></div>
                                    <div><InputLabel :for="`carga-cop-${indice}`" value="Valor pagado (COP)" /><TextInput :id="`carga-cop-${indice}`" v-model="carga.saldo_cop" type="number" min="1" step="1" class="mt-1 block w-full" placeholder="0" /><InputError class="mt-1" :message="form.errors[`cargas_madres.${indice}.saldo_cop`]" /></div>
                                </div>
                            </article>
                        </div>
                        <p v-else class="rounded-xl border border-dashed border-gray-300 bg-white p-4 text-center text-sm text-gray-500">Busca y agrega al menos una madre.</p>

                        <div class="rounded-xl bg-gray-900 p-4 text-white">
                            <p class="text-xs font-bold uppercase tracking-wide text-gray-400">Observación que se guardará</p>
                            <p class="mt-1 font-black">{{ observacionCargaMadres }}</p>
                            <div class="mt-3 flex flex-wrap gap-4 text-sm"><span v-for="(total, monedaSaldo) in totalesCargaMoneda" :key="monedaSaldo"><b>{{ Number(total.toFixed(2)) }}</b> {{ monedaSaldo }}</span><span><b>{{ moneda(totalCargaCop) }}</b> COP</span></div>
                        </div>
                        <InputError :message="form.errors.cargas_madres" />
                    </div>

                    <div class="mt-5"><InputLabel for="movimiento-valor" value="Valor en COP" /><TextInput id="movimiento-valor" :model-value="String(esCargaMadres ? totalCargaCop : form.valor)" type="number" min="1" class="mt-1 block w-full" :disabled="esCargaMadres" @update:model-value="form.valor = $event" /><p v-if="esCargaMadres" class="mt-1 text-xs text-gray-500">Se calcula sumando el valor COP de todas las madres.</p><InputError class="mt-2" :message="form.errors.valor" /></div>
                    <div class="mt-5">
                        <FormTextarea
                            id="movimiento-observaciones"
                            v-model="form.observaciones"
                            label="Observaciones"
                            :error="form.errors.observaciones"
                            :rows="3"
                            placeholder="Información adicional opcional"
                        />
                    </div>
                    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end"><SecondaryButton type="button" class="justify-center" @click="cerrarModal">Cancelar</SecondaryButton><PrimaryButton type="submit" class="justify-center" :disabled="form.processing"><i class="fa-solid fa-floppy-disk mr-2"></i>{{ form.processing ? 'Guardando…' : 'Guardar movimiento' }}</PrimaryButton></div>
                </form>
            </Modal>
        </template>
    </LayoutPageHeader>
</template>
