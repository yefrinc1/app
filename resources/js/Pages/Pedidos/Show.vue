<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import LayoutPageHeader from '@/Layouts/LayoutPageHeader.vue';
import EntregasPedido from './Partials/Entregas.vue';
import CambiarJuego from './Partials/CambiarJuego.vue';
import EditarPago from './Partials/EditarPago.vue';
import AnulacionesReembolsos from './Partials/AnulacionesReembolsos.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { mensajeActivacionInstalacion, mensajeIngresoInstalacion } from '@/Utils/mensajesPortal';
import {
    confirmarOperacion, mostrarAdvertencia, mostrarCarga, mostrarErrores, mostrarRespuesta,
    pedirTexto, verComprobante,
} from '@/Utils/alertas';
import FileInput from './Components/FileInput.vue';
import FormSelect from './Components/FormSelect.vue';
import FormTextarea from './Components/FormTextarea.vue';

const props = defineProps({
    pedido: { type: Object, required: true },
    permissions: { type: Array, default: () => [] },
    portalCliente: { type: Object, default: () => ({ activo: false }) },
    puedeCambiarCliente: { type: Boolean, default: false },
});
const can = (permiso) => props.permissions.includes(permiso);
const clienteVisible = ref({ ...props.pedido.cliente });
const cambiandoCliente = ref(false);
const busquedaCliente = ref('');
const clientesEncontrados = ref([]);
const buscandoCliente = ref(false);
const clienteSeleccionado = ref(null);
const creandoCliente = ref(false);
const cambioClienteForm = useForm({ cliente_id: null, cliente_actual_id: props.pedido.cliente_id });
const nuevoClienteForm = useForm({ cliente_actual_id: props.pedido.cliente_id, nombre: '', codigo_pais: '57', telefono: '', usuario: '', email: '', notas: '' });
let temporizadorCliente;
const sinResultadosCliente = computed(() => !creandoCliente.value && !buscandoCliente.value && busquedaCliente.value.trim().length >= 2 && !clientesEncontrados.value.length && !clienteSeleccionado.value);

watch(() => props.pedido.cliente, (cliente) => { clienteVisible.value = { ...cliente }; }, { deep: true });
watch(busquedaCliente, (valor) => {
    clearTimeout(temporizadorCliente);
    clienteSeleccionado.value = null;
    cambioClienteForm.cliente_id = null;
    if (valor.trim().length < 2) { clientesEncontrados.value = []; buscandoCliente.value = false; return; }
    buscandoCliente.value = true;
    temporizadorCliente = setTimeout(async () => {
        try {
            const { data } = await axios.get(route('pedidos.clientes.buscar'), { params: { q: valor } });
            clientesEncontrados.value = data.filter((cliente) => Number(cliente.id) !== Number(props.pedido.cliente_id));
        } catch (_) {
            clientesEncontrados.value = [];
        } finally {
            buscandoCliente.value = false;
        }
    }, 300);
});
const abrirCambioCliente = () => {
    busquedaCliente.value = '';
    clientesEncontrados.value = [];
    clienteSeleccionado.value = null;
    cambioClienteForm.reset();
    cambioClienteForm.cliente_actual_id = props.pedido.cliente_id;
    cambioClienteForm.clearErrors();
    nuevoClienteForm.reset();
    nuevoClienteForm.cliente_actual_id = props.pedido.cliente_id;
    nuevoClienteForm.clearErrors();
    creandoCliente.value = false;
    cambiandoCliente.value = true;
};
const seleccionarCliente = (cliente) => {
    clienteSeleccionado.value = cliente;
    cambioClienteForm.cliente_id = cliente.id;
    clientesEncontrados.value = [];
};
const guardarCambioCliente = async () => {
    if (!clienteSeleccionado.value) return;
    const confirmado = await confirmarOperacion({
        titulo: '¿Cambiar el cliente del pedido?',
        texto: `El pedido dejará de pertenecer a ${clienteVisible.value?.nombre || 'este cliente'} y quedará asociado a ${clienteSeleccionado.value.nombre || clienteSeleccionado.value.usuario || clienteSeleccionado.value.telefono}.`,
        confirmButtonText: 'Sí, cambiar cliente',
    });
    if (!confirmado) return;
    cambioClienteForm.patch(route('pedidos.cliente.update', props.pedido.id), {
        preserveScroll: true,
        onStart: () => mostrarCarga('Cambiando cliente…', 'Actualizando el pedido y registrando el cambio.'),
        onError: (errores) => mostrarErrores(errores, 'No se pudo cambiar el cliente'),
        onSuccess: (page) => {
            clienteVisible.value = { ...page.props.pedido.cliente };
            cambiandoCliente.value = false;
            mostrarRespuesta(page, 'Cliente cambiado correctamente.');
        },
    });
};
const abrirCreacionCliente = () => {
    const texto = busquedaCliente.value.trim();
    nuevoClienteForm.reset();
    nuevoClienteForm.cliente_actual_id = props.pedido.cliente_id;
    if (/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(texto)) nuevoClienteForm.email = texto;
    else if (/^@/.test(texto)) nuevoClienteForm.usuario = texto.replace(/^@+/, '');
    else if (/^\+?[\d\s().-]+$/.test(texto)) nuevoClienteForm.telefono = texto.replace(/\D/g, '');
    else nuevoClienteForm.nombre = texto;
    creandoCliente.value = true;
    clienteSeleccionado.value = null;
    clientesEncontrados.value = [];
};
const guardarNuevoCliente = async () => {
    const confirmado = await confirmarOperacion({
        titulo: '¿Crear y asignar este cliente?',
        texto: 'Se creará una nueva ficha y el pedido quedará asociado a ella.',
        confirmButtonText: 'Sí, crear y asignar',
    });
    if (!confirmado) return;
    nuevoClienteForm.post(route('pedidos.cliente.store', props.pedido.id), {
        preserveScroll: true,
        onStart: () => mostrarCarga('Creando cliente…', 'Guardando la ficha y actualizando el pedido.'),
        onError: (errores) => mostrarErrores(errores, 'No se pudo crear el cliente'),
        onSuccess: (page) => {
            clienteVisible.value = { ...page.props.pedido.cliente };
            cambiandoCliente.value = false;
            mostrarRespuesta(page, 'Cliente creado y asignado correctamente.');
        },
    });
};
const copiarTexto = async (texto) => {
    if (navigator.clipboard && window.isSecureContext) {
        try { await navigator.clipboard.writeText(texto); return; } catch (_) {}
    }
    const area = document.createElement('textarea');
    area.value = texto;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.left = '-9999px';
    document.body.appendChild(area);
    let copiado;
    try { area.focus(); area.select(); copiado = document.execCommand('copy'); }
    finally { area.remove(); }
    if (!copiado) throw new Error('No se pudo copiar automáticamente.');
};
const generandoPortal = ref(false);
const compartirPortal = async () => {
    if (generandoPortal.value) return;
    if (props.portalCliente.activo) {
        const url = window.location.origin + route('login', {}, false);
        try {
            await copiarTexto(mensajeIngresoInstalacion(url, props.portalCliente.email_acceso));
            await Swal.fire({ title: 'Instrucciones de instalación copiadas', text: `El cliente ingresa con ${props.portalCliente.email_acceso}.`, icon: 'success', timer: 1900, showConfirmButton: false });
        } catch (_) {
            await Swal.fire({ title: 'Copia las instrucciones de instalación', text: `El cliente ingresa con ${props.portalCliente.email_acceso}.`, input: 'textarea', inputValue: mensajeIngresoInstalacion(url, props.portalCliente.email_acceso), inputAttributes: { readonly: 'readonly' }, icon: 'info', confirmButtonText: 'Cerrar' });
        }
        return;
    }

    const confirmado = await confirmarOperacion({ titulo: '¿Generar enlace para instalar?', texto: 'Se creará el acceso privado con las instrucciones para instalar el juego y subir la evidencia de garantía.', confirmButtonText: 'Sí, generar enlace' });
    if (!confirmado) return;
    generandoPortal.value = true;
    mostrarCarga('Preparando instalación…', 'Creando el acceso seguro y las instrucciones para el cliente.');
    try {
        const { data } = await axios.post(route('clientes.portal-acceso.generar', props.pedido.cliente_id));
        const mensaje = mensajeActivacionInstalacion(data.url);
        const resultado = await Swal.fire({ title: 'Enlace de instalación preparado', text: 'Envía este mensaje al cliente. El enlace vence el ' + new Date(data.expires_at).toLocaleString('es-CO') + ' y funciona una sola vez.', input: 'textarea', inputValue: mensaje, inputAttributes: { readonly: 'readonly' }, icon: 'success', showCancelButton: true, confirmButtonText: 'Copiar instrucciones y enlace', cancelButtonText: 'Cerrar', confirmButtonColor: '#16a34a', reverseButtons: true });
        if (resultado.isConfirmed) {
            try {
                await copiarTexto(mensaje);
                await Swal.fire({ title: 'Instrucciones y enlace copiados', icon: 'success', timer: 1400, showConfirmButton: false });
            } catch (_) {
                await Swal.fire({ title: 'Enlace de instalación generado', text: 'El navegador no permitió copiarlo automáticamente. Selecciona el mensaje completo y cópialo manualmente.', input: 'textarea', inputValue: mensaje, inputAttributes: { readonly: 'readonly' }, icon: 'warning', confirmButtonText: 'Cerrar' });
            }
        }
    } catch (error) {
        await mostrarErrores(error.response?.data?.errors ?? { portal: error.response?.data?.message }, 'No se pudo preparar la instalación');
    } finally {
        generandoPortal.value = false;
    }
};



const ingresarEntero = (evento, objeto, campo) => {
    const valor = evento.target.value.replace(/[^0-9]/g, '');
    evento.target.value = valor;
    objeto[campo] = valor;
};
const fechaHoraLocal = () => {
    const fecha = new Date();
    fecha.setMinutes(fecha.getMinutes() - fecha.getTimezoneOffset());
    return fecha.toISOString().slice(0, 16);
};
const pagoForm = useForm({ metodo_pago: '', valor_bruto: '', moneda: props.pedido.moneda, fecha_pago: fechaHoraLocal(), referencia: '', comprobante: null, observaciones: '' });
const registrarPago = async () => {
    if (!pagoForm.comprobante) {
        await mostrarAdvertencia('Falta el comprobante', 'Debes adjuntar el comprobante antes de registrar el método de pago.');
        return;
    }

    const confirmado = await confirmarOperacion({
        titulo: '¿Registrar este pago?',
        texto: 'El pago quedará pendiente de aprobación.',
        confirmButtonText: 'Sí, registrar pago',
    });
    if (!confirmado) return;

    pagoForm.post(route('pedidos.pagos.store', props.pedido.id), {
        forceFormData: true,
        preserveScroll: true,
        onStart: () => mostrarCarga('Subiendo pago…', 'Guardando los datos y el comprobante.'),
        onError: (errores) => mostrarErrores(errores, 'No se pudo registrar el pago'),
        onSuccess: (page) => {
            pagoForm.reset();
            pagoForm.moneda = props.pedido.moneda;
            pagoForm.fecha_pago = fechaHoraLocal();
            mostrarRespuesta(page, 'Pago registrado y enviado a revisión.');
        },
    });
};

const liquidandoPago = ref(null);
const liquidacionForm = useForm({ valor_bruto: '', comision: 0, retencion: 0, otros_descuentos: 0, fecha_liquidacion: new Date().toISOString().slice(0, 10), comprobante: null, observaciones: '' });
const abrirLiquidacion = (pago) => {
    liquidandoPago.value = pago;
    liquidacionForm.valor_bruto = pago.valor_bruto;
    liquidacionForm.comision = 0; liquidacionForm.retencion = 0; liquidacionForm.otros_descuentos = 0;
};
const netoLiquidacion = computed(() => Math.max(0, Number(liquidacionForm.valor_bruto || 0) - Number(liquidacionForm.comision || 0) - Number(liquidacionForm.retencion || 0) - Number(liquidacionForm.otros_descuentos || 0)));
const guardarLiquidacion = async () => {
    const confirmado = await confirmarOperacion({
        titulo: '¿Guardar valor neto?',
        texto: `Se registrará un neto recibido de ${dinero(netoLiquidacion.value)}.`,
        confirmButtonText: 'Sí, guardar liquidación',
    });
    if (!confirmado) return;

    liquidacionForm.post(route('pedidos.pagos.liquidaciones.store', liquidandoPago.value.id), {
        forceFormData: true,
        preserveScroll: true,
        onStart: () => mostrarCarga('Subiendo liquidación…', 'Guardando el valor neto y su comprobante.'),
        onError: (errores) => mostrarErrores(errores, 'No se pudo registrar el neto'),
        onSuccess: (page) => {
            liquidacionForm.reset();
            liquidandoPago.value = null;
            mostrarRespuesta(page, 'Liquidación registrada correctamente.');
        },
    });
};

const aprobar = async (pago) => {
    const confirmado = await confirmarOperacion({
        titulo: '¿Aprobar pago?',
        texto: `Confirma que el pago de ${dinero(pago.valor_bruto, pago.moneda)} es válido.`,
        confirmButtonText: 'Sí, aprobar pago',
    });
    if (!confirmado) return;
    router.patch(route('pedidos.pagos.aprobar', pago.id), {}, {
        preserveScroll: true,
        onStart: () => mostrarCarga('Aprobando pago…'),
        onSuccess: (page) => mostrarRespuesta(page, 'Pago aprobado correctamente.'),
        onError: (errores) => mostrarErrores(errores, 'No se pudo aprobar el pago'),
    });
};
const rechazar = async (pago) => {
    const motivo = await pedirTexto({ titulo: 'Rechazar pago', etiqueta: 'Motivo del rechazo', confirmButtonText: 'Rechazar' });
    if (!motivo) return;
    router.patch(route('pedidos.pagos.rechazar', pago.id), { motivo_rechazo: motivo }, {
        preserveScroll: true,
        onStart: () => mostrarCarga('Rechazando pago…'),
        onSuccess: (page) => mostrarRespuesta(page, 'Pago rechazado.'),
        onError: (errores) => mostrarErrores(errores, 'No se pudo rechazar el pago'),
    });
};
const cancelar = async () => {
    const motivo = await pedirTexto({ titulo: 'Cancelar pedido', etiqueta: 'Motivo de cancelación', confirmButtonText: 'Cancelar pedido', minimo: 5 });
    if (!motivo) return;
    router.patch(route('pedidos.cancelar', props.pedido.id), { motivo }, {
        preserveScroll: true,
        onStart: () => mostrarCarga('Cancelando pedido…'),
        onSuccess: (page) => mostrarRespuesta(page, 'Pedido cancelado correctamente.'),
        onError: (errores) => mostrarErrores(errores, 'No se pudo cancelar el pedido'),
    });
};

const dinero = (valor, moneda = props.pedido.moneda) => new Intl.NumberFormat('es-CO', { style: 'currency', currency: moneda, maximumFractionDigits: 0 }).format(Number(valor || 0));
const fechaHora = (valor) => valor ? new Date(valor).toLocaleString('es-CO', { dateStyle: 'medium', timeStyle: 'short' }) : 'Sin fecha registrada';
const color = (estado) => ({ aprobado: 'bg-green-100 text-green-700', pagado: 'bg-green-100 text-green-700', completado: 'bg-green-100 text-green-700', rechazado: 'bg-red-100 text-red-700', cancelado: 'bg-red-100 text-red-700', parcial: 'bg-amber-100 text-amber-700', parcial_anulado: 'bg-amber-100 text-amber-700', anulado: 'bg-red-100 text-red-700', reemplazado: 'bg-blue-100 text-blue-700', resuelto: 'bg-blue-100 text-blue-700', pago_parcial: 'bg-amber-100 text-amber-700', reembolso_parcial: 'bg-orange-100 text-orange-700', reembolsado: 'bg-purple-100 text-purple-700', pendiente: 'bg-gray-100 text-gray-700', en_proceso: 'bg-blue-100 text-blue-700' }[estado] ?? 'bg-gray-100 text-gray-700');
const etiquetaEstado = (estado) => ({
    pendiente_revision: 'Pendiente de revisión',
    pendiente_inventario: 'Pendiente de inventario',
    anulado: 'Anulado',
    parcial_anulado: 'Parcialmente anulado',
    reemplazado: 'Reemplazado',
    resuelto: 'Resuelto',
    pago_parcial: 'Pago parcial',
    reembolso_parcial: 'Reembolso parcial',
    en_proceso: 'En proceso',
}[estado] ?? String(estado || '').replaceAll('_', ' '));
</script>

<template>
    <Head :title="pedido.codigo" />
    <LayoutPageHeader>
        <template #titulo-pagina>
            <div class="flex flex-col justify-between gap-4 md:flex-row md:items-center">
                <div><div class="flex flex-wrap items-center gap-2"><h1 class="text-xl font-black text-gray-900">{{ pedido.codigo }}</h1><span class="rounded-full px-2.5 py-1 text-xs font-bold" :class="color(pedido.estado)">{{ pedido.estado }}</span></div><p class="text-sm text-gray-500">Creado {{ new Date(pedido.created_at).toLocaleString('es-CO') }}</p></div>
                <div class="flex gap-2"><Link :href="route('pedidos.index')"><SecondaryButton type="button"><i class="fa-solid fa-arrow-left mr-2"></i>Volver</SecondaryButton></Link><DangerButton v-if="can('pedidos.cancelar') && pedido.estado_financiero !== 'pagado' && !['cancelado','completado','reembolsado'].includes(pedido.estado)" type="button" @click="cancelar"><i class="fa-solid fa-ban mr-2"></i>Cancelar</DangerButton></div>
            </div>
        </template>

        <template #contenido-pagina>
            <div class="space-y-6">
                <div v-if="pedido.estado_financiero === 'reembolsado'" class="rounded-2xl border border-purple-300 bg-purple-50 p-5 text-purple-900 shadow">
                    <p class="font-black">Pedido cerrado por reembolso total</p>
                    <p class="mt-1 text-sm">Todos los pagos aprobados fueron reembolsados. Ya no se pueden registrar pagos ni generar entregas.</p>
                </div>

                <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
                    <div class="rounded-xl border border-gray-100 bg-white p-5 shadow">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0"><p class="text-xs font-bold uppercase text-gray-500"><i class="fa-solid fa-user mr-2 text-blue-500"></i>Cliente</p><p class="mt-2 truncate font-black">{{ clienteVisible?.nombre || clienteVisible?.usuario || clienteVisible?.telefono }}</p><p class="truncate text-sm text-gray-500">{{ clienteVisible?.telefono }} · {{ clienteVisible?.email }}</p></div>
                            <button v-if="puedeCambiarCliente" type="button" class="shrink-0 rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1.5 text-xs font-bold text-blue-700 transition hover:bg-blue-100" @click="abrirCambioCliente"><i class="fa-solid fa-user-group mr-1"></i>Cambiar</button>
                        </div>
                        <p v-if="can('clientes.editar') && !puedeCambiarCliente" class="mt-2 text-xs font-semibold text-amber-700"><i class="fa-solid fa-lock mr-1"></i>Bloqueado porque ya se generó inventario.</p>
                    </div>
                    <div class="rounded-xl border border-gray-100 bg-white p-5 shadow"><p class="text-xs font-bold uppercase text-gray-500"><i class="fa-solid fa-receipt mr-2 text-red-500"></i>Total</p><p class="mt-2 text-2xl font-black">{{ dinero(pedido.total) }}</p><p class="text-sm text-gray-500">Canal: {{ pedido.canal_venta }}</p></div>
                    <div class="rounded-xl border border-green-100 bg-gradient-to-br from-white to-green-50 p-5 shadow"><p class="text-xs font-bold uppercase text-gray-500">Saldo pagado vigente</p><p class="mt-2 text-2xl font-black text-green-600">{{ dinero(pedido.total_pagado) }}</p><span class="rounded-lg px-2 py-1 text-xs font-bold" :class="color(pedido.estado_pago)">{{ pedido.estado_pago }}</span></div>
                    <div class="rounded-xl border border-red-100 bg-gradient-to-br from-white to-red-50 p-5 shadow"><p class="text-xs font-bold uppercase text-gray-500">Saldo pendiente</p><p class="mt-2 text-2xl font-black text-red-600">{{ dinero(pedido.saldo_pendiente) }}</p><span class="rounded-lg px-2 py-1 text-xs font-bold" :class="color(pedido.estado_entrega)">Entrega {{ pedido.estado_entrega }}</span></div>
                    <div class="rounded-xl border border-purple-100 bg-gradient-to-br from-white to-purple-50 p-5 shadow"><p class="text-xs font-bold uppercase text-gray-500">Estado financiero</p><p class="mt-2 text-xl font-black">{{ etiquetaEstado(pedido.estado_financiero) }}</p><p class="text-sm text-gray-500">Reembolsado: {{ dinero(pedido.total_reembolsado) }}</p><span class="rounded-lg px-2 py-1 text-xs font-bold" :class="color(pedido.estado_financiero)">{{ etiquetaEstado(pedido.estado_financiero) }}</span></div>
                </section>

                <section class="flex flex-col gap-4 rounded-2xl border border-blue-200 bg-gradient-to-r from-blue-50 to-purple-50 p-5 shadow sm:flex-row sm:items-center sm:justify-between">
                    <div><p class="font-black text-blue-900"><i class="fa-solid fa-download mr-2"></i>Instalación mediante el portal</p><p class="mt-1 text-sm text-blue-700">{{ portalCliente.activo ? `Cuenta activa: ${portalCliente.email_acceso}. Copia las instrucciones para que instale el juego y suba la evidencia.` : 'Genera el enlace de instalación para que active su cuenta, siga el video y suba la evidencia de garantía.' }}</p></div>
                    <PrimaryButton v-if="can('clientes.editar')" type="button" class="w-full shrink-0 justify-center sm:w-auto" :disabled="generandoPortal" @click="compartirPortal"><i class="mr-2" :class="portalCliente.activo ? 'fa-solid fa-copy' : 'fa-solid fa-link'"></i>{{ generandoPortal ? 'Generando…' : (portalCliente.activo ? 'Copiar instrucciones de instalación' : 'Generar enlace de instalación') }}</PrimaryButton><p v-else class="text-sm text-blue-700">Necesitas el permiso de editar clientes para generar o copiar las instrucciones.</p>
                </section>

                <section class="bg-white p-4 shadow sm:rounded-lg sm:p-8">
                    <h2 class="font-black text-gray-900">🎮 Juegos solicitados</h2>
                    <div class="mt-4 overflow-x-auto rounded-lg shadow"><table class="min-w-full border border-gray-200 text-sm"><thead><tr class="border-b bg-gray-100"><th class="p-3 text-left">Juego</th><th class="p-3 text-left">Licencia</th><th class="p-3 text-left">Cantidad</th><th class="p-3 text-left">Generadas</th><th class="p-3 text-left">Valor</th><th class="p-3 text-left">Estado</th><th class="p-3 text-left">Acciones</th></tr></thead><tbody><tr v-for="detalle in pedido.detalles" :key="detalle.id" class="border-b hover:bg-gray-100"><td class="p-3"><div class="min-w-[220px] rounded-lg bg-gray-50 p-2 font-bold"><i class="fa-solid fa-gamepad mr-2 text-blue-500"></i>{{ detalle.juego }}</div></td><td class="p-3"><span class="rounded-lg bg-indigo-100 px-3 py-1 text-xs font-bold text-indigo-800">{{ detalle.tipo_cuenta }}</span> <span class="rounded-lg bg-slate-100 px-3 py-1 text-xs font-bold text-slate-800">{{ detalle.consola }}</span></td><td class="p-3">{{ detalle.cantidad }}</td><td class="p-3">{{ detalle.cantidad_generada }}</td><td class="p-3"><span class="rounded-lg bg-gradient-to-r from-green-100 to-green-200 px-3 py-1 font-bold text-green-900 shadow-sm">{{ dinero(detalle.subtotal) }}</span></td><td class="p-3"><span class="rounded-lg px-2 py-1 text-xs font-bold" :class="color(detalle.estado)">{{ etiquetaEstado(detalle.estado) }}</span></td><td class="p-3"><CambiarJuego :pedido="pedido" :detalle="detalle" :permitido="can('pedidos.entregar')" /></td></tr></tbody></table></div>
                </section>

                <EntregasPedido :pedido="pedido" :can="can" />

                <AnulacionesReembolsos :pedido="pedido" :can="can" />

                <section class="bg-white p-4 shadow sm:rounded-lg sm:p-8">
                    <div class="flex items-center justify-between"><div><h2 class="font-black text-gray-900">💳 Pagos y comprobantes</h2><p class="text-sm text-gray-500">Solo los pagos aprobados suman al pedido.</p></div></div>
                    <div class="mt-4 space-y-3">
                        <article v-for="pago in pedido.pagos" :key="pago.id" class="rounded-xl border border-gray-100 bg-gray-50 p-4">
                            <div class="flex flex-col justify-between gap-3 lg:flex-row lg:items-center">
                                <div><div class="flex items-center gap-2"><strong class="rounded-lg bg-gradient-to-r from-green-100 to-green-200 px-3 py-1 text-green-900 shadow-sm">{{ dinero(pago.valor_bruto, pago.moneda) }}</strong><span class="rounded-lg px-2 py-1 text-xs font-bold" :class="color(pago.estado)">{{ pago.estado }}</span></div><p class="mt-2 text-sm text-gray-500"><i class="fa-solid fa-credit-card mr-2 text-purple-500"></i>{{ pago.metodo_pago }} · {{ pago.referencia || 'Sin referencia' }}</p><p class="text-sm font-semibold text-gray-600">📅 {{ fechaHora(pago.fecha_pago) }}</p><p v-if="pago.estado === 'aprobado' && String(pago.metodo_pago || '').toLowerCase() === 'jumpseller' && !pago.liquidaciones?.length" class="mt-1 text-sm font-semibold text-amber-700">Falta registrar el valor neto. Sin eso no se puede generar inventario.</p><p v-if="pago.motivo_rechazo" class="text-sm text-red-600">{{ pago.motivo_rechazo }}</p></div>
                                <div class="flex flex-wrap gap-2"><EditarPago :pedido="pedido" :pago="pago" :permissions="permissions" /><SecondaryButton v-if="pago.comprobante_path" type="button" @click="verComprobante(route('pedidos.pagos.comprobante', pago.id), 'Comprobante del pago')"><i class="fa-solid fa-eye mr-2"></i>Comprobante</SecondaryButton><PrimaryButton v-if="can('pagos.revisar') && pago.estado === 'pendiente'" type="button" @click="aprobar(pago)"><i class="fa-solid fa-check mr-2"></i>Aprobar</PrimaryButton><DangerButton v-if="can('pagos.revisar') && pago.estado === 'pendiente'" type="button" @click="rechazar(pago)"><i class="fa-solid fa-xmark mr-2"></i>Rechazar</DangerButton><PrimaryButton v-if="can('pagos.revisar') && pago.estado === 'aprobado' && !['completado','cancelado','reembolsado'].includes(pedido.estado)" type="button" @click="abrirLiquidacion(pago)"><i class="fa-solid fa-calculator mr-2"></i>Registrar neto</PrimaryButton></div>
                            </div>
                            <div v-if="pago.liquidaciones?.length" class="mt-3 border-t pt-3"><p class="text-xs font-bold uppercase text-gray-500">Liquidaciones</p><div v-for="liq in pago.liquidaciones" :key="liq.id" class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-100 bg-white p-3 text-sm"><span>Bruto {{ dinero(liq.valor_bruto) }} · Costos {{ dinero(Number(liq.comision)+Number(liq.retencion)+Number(liq.otros_descuentos)) }}</span><div class="flex items-center gap-2"><strong class="text-green-700">Neto {{ dinero(liq.valor_neto) }}</strong><SecondaryButton v-if="liq.comprobante_path" type="button" class="px-3 py-1.5 text-xs" @click="verComprobante(route('pedidos.pagos.liquidaciones.comprobante', [pago.id, liq.id]), 'Comprobante del valor neto')"><i class="fa-solid fa-paperclip mr-2"></i>Ver adjunto</SecondaryButton></div></div></div>
                        </article>
                        <p v-if="!pedido.pagos.length" class="rounded-xl border border-dashed p-6 text-center text-sm text-gray-500">Todavía no hay pagos.</p>
                    </div>

                    <form v-if="can('pagos.subir') && pedido.estado !== 'cancelado' && pedido.estado_financiero !== 'reembolsado'" class="mt-5 min-w-0 overflow-hidden rounded-2xl border border-red-100 bg-gradient-to-br from-white via-red-50 to-amber-50 p-4 shadow-md" @submit.prevent="registrarPago">
                        <h3 class="font-bold text-gray-900"><i class="fa-solid fa-plus-circle mr-2 text-red-600"></i>Agregar pago</h3>
                        <div class="mt-4 grid min-w-0 gap-4 md:grid-cols-2 xl:grid-cols-6">
                            <FormSelect id="nuevo-metodo" v-model="pagoForm.metodo_pago" label="Método" :error="pagoForm.errors.metodo_pago" icon="fa-solid fa-credit-card" required><option value="">Seleccionar</option><option>Bancolombia</option><option>Nequi</option><option>Mercado Pago</option><option>Jumpseller</option><option>Efectivo</option><option>Otro</option></FormSelect>
                            <div class="min-w-0"><InputLabel for="nuevo-valor" value="Valor bruto" /><TextInput id="nuevo-valor" :model-value="pagoForm.valor_bruto" @input="ingresarEntero($event, pagoForm, 'valor_bruto')" required type="text" inputmode="numeric" pattern="[0-9]*" class="mt-1 block w-full" /><InputError class="mt-2" :message="pagoForm.errors.valor_bruto" /></div>
                            <div class="min-w-0"><InputLabel for="nueva-fecha" value="Fecha y hora" /><TextInput id="nueva-fecha" v-model="pagoForm.fecha_pago" type="datetime-local" class="mt-1 block w-full" /><InputError class="mt-2" :message="pagoForm.errors.fecha_pago" /></div>
                            <div class="min-w-0"><InputLabel for="nueva-referencia" value="Referencia" /><TextInput id="nueva-referencia" v-model="pagoForm.referencia" class="mt-1 block w-full" /><InputError class="mt-2" :message="pagoForm.errors.referencia" /></div>
                            <div class="min-w-0 xl:col-span-2"><FileInput id="nuevo-comprobante" label="Comprobante obligatorio" :file-name="pagoForm.comprobante?.name" :error="pagoForm.errors.comprobante" required @change="pagoForm.comprobante = $event.target.files[0] ?? null" /></div>
                            <div class="min-w-0 md:col-span-2 xl:col-span-5"><InputLabel for="nueva-observacion" value="Observaciones" /><TextInput id="nueva-observacion" v-model="pagoForm.observaciones" class="mt-1 block w-full" placeholder="Opcional" /></div>
                            <div class="flex items-end"><PrimaryButton class="w-full justify-center" :disabled="pagoForm.processing"><i class="fa-solid fa-floppy-disk mr-2"></i>{{ pagoForm.processing ? 'Registrando…' : 'Registrar pago' }}</PrimaryButton></div>
                        </div>
                    </form>
                </section>

                <section class="bg-white p-4 shadow sm:rounded-lg sm:p-8"><h2 class="font-black">🕒 Historial</h2><div class="mt-4 space-y-3"><div v-for="evento in pedido.historial" :key="evento.id" class="rounded-r-lg border-l-4 border-red-500 bg-gray-50 px-4 py-3"><p class="font-semibold">{{ evento.descripcion }}</p><p class="text-xs text-gray-500">{{ evento.usuario?.name || 'Sistema' }} · {{ new Date(evento.created_at).toLocaleString('es-CO') }}</p></div></div></section>
            </div>

            <Modal :show="Boolean(liquidandoPago)" @close="liquidandoPago = null">
                <form v-if="liquidandoPago" class="min-w-0 overflow-hidden p-4 sm:p-6" @submit.prevent="guardarLiquidacion">
                    <div class="flex justify-between"><div><h2 class="text-lg font-bold text-gray-900">Liquidación real de Jumpseller</h2><p class="text-sm text-gray-500">Pago #{{ liquidandoPago.id }}</p></div><SecondaryButton type="button" class="h-8 w-8 justify-center" @click="liquidandoPago = null"><i class="fa-solid fa-xmark"></i></SecondaryButton></div>
                    <div class="mt-5 grid min-w-0 gap-4 md:grid-cols-2"><div class="min-w-0"><InputLabel for="liq-bruto" value="Valor bruto" /><TextInput id="liq-bruto" v-model="liquidacionForm.valor_bruto" type="number" required class="mt-1 block w-full" /></div><div class="min-w-0"><InputLabel for="liq-comision" value="Comisión" /><TextInput id="liq-comision" v-model="liquidacionForm.comision" type="number" min="0" class="mt-1 block w-full" /></div><div class="min-w-0"><InputLabel for="liq-retencion" value="Retención/impuestos" /><TextInput id="liq-retencion" v-model="liquidacionForm.retencion" type="number" min="0" class="mt-1 block w-full" /></div><div class="min-w-0"><InputLabel for="liq-descuentos" value="Otros descuentos" /><TextInput id="liq-descuentos" v-model="liquidacionForm.otros_descuentos" type="number" min="0" class="mt-1 block w-full" /></div><div class="min-w-0"><InputLabel for="liq-fecha" value="Fecha" /><TextInput id="liq-fecha" v-model="liquidacionForm.fecha_liquidacion" type="date" required class="mt-1 block w-full" /></div><FileInput id="liq-comprobante" label="Segundo comprobante" :file-name="liquidacionForm.comprobante?.name" @change="liquidacionForm.comprobante = $event.target.files[0] ?? null" /></div>
                    <div class="mt-5 flex items-center justify-between rounded-xl bg-green-50 p-4"><span class="font-bold text-green-800">Valor neto recibido</span><strong class="text-xl text-green-700">{{ dinero(netoLiquidacion) }}</strong></div>
                    <PrimaryButton class="mt-5 w-full justify-center py-3" :disabled="liquidacionForm.processing"><i class="fa-solid fa-floppy-disk mr-2"></i>Guardar liquidación</PrimaryButton>
                </form>
            </Modal>
            <Modal :show="cambiandoCliente" max-width="2xl" @close="!cambioClienteForm.processing && (cambiandoCliente = false)">
                <form class="min-w-0 overflow-hidden p-6" @submit.prevent="creandoCliente ? guardarNuevoCliente() : guardarCambioCliente()">
                    <div class="mb-5 flex items-start justify-between gap-4 border-b border-gray-100 pb-4">
                        <div><h2 class="text-lg font-black text-gray-900"><i class="fa-solid fa-user-group mr-2 text-blue-600"></i>Cambiar cliente del pedido</h2><p class="mt-1 text-sm text-gray-500">Busca el cliente correcto. Solo puedes hacer este cambio antes de generar inventario.</p></div>
                        <button type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-gray-500 hover:bg-gray-100" @click="cambiandoCliente = false"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-gray-50 p-4">
                        <p class="text-xs font-bold uppercase text-gray-500">Cliente actual</p>
                        <p class="mt-1 font-black text-gray-900">{{ clienteVisible?.nombre || clienteVisible?.usuario || clienteVisible?.telefono }}</p>
                        <p class="text-sm text-gray-500">{{ clienteVisible?.telefono }} · {{ clienteVisible?.email || clienteVisible?.usuario }}</p>
                    </div>
                    <div v-if="!creandoCliente" class="relative mt-5">
                        <InputLabel for="cambiar-cliente-buscar" value="Buscar nuevo cliente" />
                        <TextInput id="cambiar-cliente-buscar" v-model="busquedaCliente" class="mt-1 block w-full" placeholder="Nombre, teléfono, Instagram o correo..." autocomplete="off" />
                        <p v-if="buscandoCliente" class="mt-2 text-sm font-semibold text-gray-500"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Buscando...</p>
                        <div v-if="clientesEncontrados.length" class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border border-gray-200 bg-white shadow-lg">
                            <button v-for="cliente in clientesEncontrados" :key="cliente.id" type="button" class="block w-full border-b p-3 text-left text-sm transition hover:bg-blue-50" @click="seleccionarCliente(cliente)"><span class="block font-bold text-gray-900"><i class="fa-solid fa-user mr-2 text-blue-500"></i>{{ cliente.nombre || cliente.usuario || cliente.telefono }}</span><span class="mt-1 block text-gray-500">{{ cliente.telefono }} · {{ cliente.email || cliente.usuario }}</span></button>
                        </div>
                        <div v-if="sinResultadosCliente" class="mt-4 rounded-xl border border-dashed border-amber-300 bg-amber-50 p-4">
                            <p class="text-sm font-semibold text-amber-900">No encontramos un cliente con “{{ busquedaCliente }}”.</p>
                            <PrimaryButton type="button" class="mt-3 w-full justify-center sm:w-auto" @click="abrirCreacionCliente"><i class="fa-solid fa-user-plus mr-2"></i>Crear nuevo cliente</PrimaryButton>
                        </div>
                    </div>
                    <div v-if="clienteSeleccionado" class="mt-5 rounded-xl border border-green-200 bg-green-50 p-4">
                        <p class="text-xs font-bold uppercase text-green-700"><i class="fa-solid fa-circle-check mr-1"></i>Nuevo cliente seleccionado</p>
                        <p class="mt-1 font-black text-green-900">{{ clienteSeleccionado.nombre || clienteSeleccionado.usuario || clienteSeleccionado.telefono }}</p>
                        <p class="text-sm text-green-700">{{ clienteSeleccionado.telefono }} · {{ clienteSeleccionado.email || clienteSeleccionado.usuario }}</p>
                    </div>
                    <div v-if="creandoCliente" class="mt-5">
                        <div class="mb-4 flex items-center justify-between"><div><p class="font-black text-gray-900"><i class="fa-solid fa-user-plus mr-2 text-green-600"></i>Nuevo cliente</p><p class="text-sm text-gray-500">Registra sus datos y se asignará al pedido inmediatamente.</p></div><SecondaryButton type="button" @click="creandoCliente = false"><i class="fa-solid fa-arrow-left mr-2"></i>Volver a buscar</SecondaryButton></div>
                        <div class="grid min-w-0 grid-cols-1 gap-4 md:grid-cols-2">
                            <div><InputLabel for="nuevo-cliente-nombre" value="Nombre" /><TextInput id="nuevo-cliente-nombre" v-model="nuevoClienteForm.nombre" class="mt-1 block w-full" /><InputError class="mt-2" :message="nuevoClienteForm.errors.nombre" /></div>
                            <div class="min-w-0"><InputLabel for="nuevo-cliente-telefono" value="Teléfono" /><div class="mt-1 grid min-w-0 grid-cols-[80px_minmax(0,1fr)]"><TextInput id="nuevo-cliente-pais" v-model="nuevoClienteForm.codigo_pais" class="block w-full rounded-r-none text-center" maxlength="5" placeholder="57" /><TextInput id="nuevo-cliente-telefono" v-model="nuevoClienteForm.telefono" class="block w-full rounded-l-none" placeholder="3001234567" /></div><InputError class="mt-2" :message="nuevoClienteForm.errors.codigo_pais || nuevoClienteForm.errors.telefono" /></div>
                            <div><InputLabel for="nuevo-cliente-instagram" value="Instagram" /><TextInput id="nuevo-cliente-instagram" v-model="nuevoClienteForm.usuario" class="mt-1 block w-full" placeholder="@usuario" /><InputError class="mt-2" :message="nuevoClienteForm.errors.usuario" /></div>
                            <div><InputLabel for="nuevo-cliente-email" value="Correo" /><TextInput id="nuevo-cliente-email" v-model="nuevoClienteForm.email" type="email" class="mt-1 block w-full" /><InputError class="mt-2" :message="nuevoClienteForm.errors.email" /></div>
                            <FormTextarea id="nuevo-cliente-notas" v-model="nuevoClienteForm.notas" label="Notas" class="md:col-span-2" :error="nuevoClienteForm.errors.notas" />
                        </div>
                    </div>
                    <InputError v-if="!creandoCliente" class="mt-2" :message="cambioClienteForm.errors.cliente_id || cambioClienteForm.errors.cliente_actual_id || cambioClienteForm.errors.cliente" />
                    <InputError v-else class="mt-2" :message="nuevoClienteForm.errors.cliente_actual_id || nuevoClienteForm.errors.cliente" />
                    <div class="mt-6 flex flex-col-reverse gap-3 border-t border-gray-100 pt-5 sm:flex-row sm:justify-end">
                        <SecondaryButton type="button" class="w-full justify-center sm:w-auto" :disabled="cambioClienteForm.processing || nuevoClienteForm.processing" @click="cambiandoCliente = false">Cancelar</SecondaryButton>
                        <PrimaryButton v-if="!creandoCliente" class="w-full justify-center sm:w-auto" :disabled="!clienteSeleccionado || cambioClienteForm.processing"><i class="fa-solid fa-right-left mr-2"></i>{{ cambioClienteForm.processing ? 'Cambiando…' : 'Cambiar cliente' }}</PrimaryButton>
                        <PrimaryButton v-else class="w-full justify-center sm:w-auto" :disabled="nuevoClienteForm.processing"><i class="fa-solid fa-user-plus mr-2"></i>{{ nuevoClienteForm.processing ? 'Creando…' : 'Crear y asignar' }}</PrimaryButton>
                    </div>
                </form>
            </Modal>
        </template>
    </LayoutPageHeader>
</template>
