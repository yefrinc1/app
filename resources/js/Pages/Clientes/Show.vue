<script setup>
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import Modal from '@/Components/Modal.vue';
import LayoutPageHeader from '@/Layouts/LayoutPageHeader.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import {
    mensajeActivacionCandado,
    mensajeActivacionInstalacion,
    mensajeIngresoCandado,
    mensajeIngresoInstalacion,
} from '@/Utils/mensajesPortal';
import 'sweetalert2/dist/sweetalert2.min.css';
import Pagination from '@/Pages/Pedidos/Components/Pagination.vue';
import SectionCard from '@/Pages/Pedidos/Components/SectionCard.vue';
import ClienteFormModal from './Components/ClienteFormModal.vue';
import { confirmarOperacion, mostrarCarga, mostrarErrores } from '@/Utils/alertas';
import { copiarTexto } from '@/Utils/portapapeles';

const props = defineProps({ cliente: Object, pedidos: Object, juegos: Array, resumen: Object, puedeEditar: Boolean, puedeGenerarCodigo: Boolean, portal: Object });
const editando = ref(false);
const juegoSeleccionado = ref(null);
const clienteVisible = ref({ ...props.cliente });
const dinero = (valor, moneda = 'COP') => new Intl.NumberFormat('es-CO', { style: 'currency', currency: moneda, maximumFractionDigits: 0 }).format(Number(valor || 0));
const fechaHora = (valor) => new Date(valor).toLocaleString('es-CO', { dateStyle: 'medium', timeStyle: 'short' });
const fechaCorta = (valor) => valor ? new Date(valor).toLocaleDateString('es-CO', { day: '2-digit', month: 'short', year: 'numeric' }) : '';
const etiqueta = (estado) => String(estado || '').replaceAll('_', ' ');
const color = (estado) => ({ pagado: 'bg-green-100 text-green-800', completado: 'bg-green-100 text-green-800', parcial: 'bg-amber-100 text-amber-800', en_proceso: 'bg-blue-100 text-blue-800', cancelado: 'bg-red-100 text-red-800', pendiente: 'bg-gray-100 text-gray-800', reembolsado: 'bg-purple-100 text-purple-800', reembolso_parcial: 'bg-orange-100 text-orange-800', pago_parcial: 'bg-amber-100 text-amber-800' }[estado] ?? 'bg-gray-100 text-gray-800');
const garantiaTexto = (estado) => ({
    activa: 'Garantía activa',
    antigua: 'Garantía anterior',
    en_revision: 'En revisión',
    requiere_correccion: 'Requiere corrección',
}[estado] ?? 'Sin garantía');
const garantiaColorTarjeta = (estado) => ({
    activa: 'bg-emerald-500 text-white',
    antigua: 'bg-amber-400 text-slate-900',
    en_revision: 'bg-sky-500 text-white',
    requiere_correccion: 'bg-orange-500 text-white',
}[estado] ?? 'bg-red-600 text-white');
const garantiaColor = (estado) => ({
    activa: 'bg-emerald-100 text-emerald-800',
    antigua: 'bg-amber-100 text-amber-800',
    en_revision: 'bg-sky-100 text-sky-800',
    requiere_correccion: 'bg-orange-100 text-orange-800',
}[estado] ?? 'bg-red-100 text-red-800');
const clienteActualizado = (cliente) => { clienteVisible.value = { ...clienteVisible.value, ...cliente }; };
const abrirJuego = (juego) => { juegoSeleccionado.value = juego; };
const cerrarJuego = () => { juegoSeleccionado.value = null; codigoGeneradoPorCuenta.value = {}; };
const totalSolicitudes = (item) => (item?.cuentas || []).reduce((total, cuenta) => total + (cuenta.solicitudes?.length || 0), 0);
const solicitudesJuego = (item) => (item?.cuentas || []).flatMap((cuenta) => cuenta.solicitudes || []);
const copiarDato = async (valor, titulo) => {
    if (!valor) return;
    try {
        await copiarTexto(valor);
        await Swal.fire({ title: `${titulo} copiado`, icon: 'success', timer: 1200, showConfirmButton: false });
    } catch (_) {
        await Swal.fire({ title: titulo, text: valor, icon: 'info', confirmButtonText: 'Cerrar' });
    }
};
const generandoCodigo = ref(false);
const codigoGeneradoPorCuenta = ref({});
const codigoDeCuenta = (cuenta) => codigoGeneradoPorCuenta.value[cuenta?.usuario] ?? null;
const textoCodigo = (codigo) => `🔑 Código de verificación: ${codigo}`;
const generarCodigoCuenta = async (cuenta) => {
    if (!cuenta?.usuario || generandoCodigo.value) return;
    generandoCodigo.value = true;
    mostrarCarga('Generando código…', 'Buscando un código disponible para esta cuenta.');
    try {
        const { data } = await axios.get(route('codigo-generar-disponible'), { params: { correo: cuenta.usuario } });
        if (!data || (Array.isArray(data) && !data.length) || (!data.codigo && !data.mensaje)) {
            await Swal.fire({ title: 'Este correo no tiene códigos registrados', icon: 'error', confirmButtonColor: '#dc2626' });
            return;
        }
        if (data.mensaje) {
            await Swal.fire({ title: data.mensaje, icon: 'warning', confirmButtonColor: '#d97706' });
            return;
        }
        codigoGeneradoPorCuenta.value = {
            ...codigoGeneradoPorCuenta.value,
            [cuenta.usuario]: { codigo: data.codigo, ultimo: Boolean(data.ultimo_codigo) },
        };
        const resultado = await Swal.fire({
            title: textoCodigo(data.codigo),
            text: data.ultimo_codigo ? 'Ya no quedan más códigos. Notificar al administrador.' : '',
            icon: data.ultimo_codigo ? 'warning' : 'success',
            confirmButtonText: 'Copiar',
            confirmButtonColor: '#16a34a',
            showCancelButton: true,
            cancelButtonText: 'Cerrar',
            reverseButtons: true,
        });
        if (resultado.isConfirmed) {
            await copiarDato(textoCodigo(data.codigo), 'Código');
        }
    } catch (error) {
        await mostrarErrores(error.response?.data?.errors ?? { codigo: error.response?.data?.message || 'No se pudo generar el código' }, 'No se pudo generar el código');
    } finally {
        generandoCodigo.value = false;
    }
};
const generandoAcceso = ref(false);
const datosProposito = (proposito) => proposito === 'candado'
    ? {
        nombre: 'solucionar el candado',
        activacion: mensajeActivacionCandado,
        ingreso: mensajeIngresoCandado,
    }
    : {
        nombre: 'instalar el juego',
        activacion: mensajeActivacionInstalacion,
        ingreso: mensajeIngresoInstalacion,
    };
const generarAcceso = async (proposito) => {
    const datos = datosProposito(proposito);
    const confirmado = await confirmarOperacion({
        titulo: `¿Generar enlace para ${datos.nombre}?`,
        texto: 'Se creará un enlace privado de activación, válido una sola vez, con el mensaje correspondiente. También se vincularán sus ventas antiguas.',
        confirmButtonText: 'Sí, generar enlace',
    });
    if (!confirmado) return;
    generandoAcceso.value = true;
    mostrarCarga('Generando acceso…', `Preparando las instrucciones para ${datos.nombre}.`);
    try {
        const { data } = await axios.post(route('clientes.portal-acceso.generar', clienteVisible.value.id));
        const mensaje = datos.activacion(data.url);
        const resultado = await Swal.fire({
            title: `Enlace para ${datos.nombre} listo`,
            text: 'Envía el mensaje completo al cliente. El enlace vence el ' + new Date(data.expires_at).toLocaleString('es-CO') + ' y funciona una sola vez.',
            input: 'textarea', inputValue: mensaje, inputAttributes: { readonly: 'readonly' },
            icon: 'success', confirmButtonText: 'Copiar mensaje y enlace', confirmButtonColor: '#16a34a',
            showCancelButton: true, cancelButtonText: 'Cerrar', reverseButtons: true,
        });
        if (resultado.isConfirmed) {
            try {
                await copiarTexto(mensaje);
                await Swal.fire({ title: 'Mensaje y enlace copiados', icon: 'success', timer: 1400, showConfirmButton: false });
            } catch (_) {
                await Swal.fire({ title: 'Enlace generado', text: 'El navegador no permitió copiarlo automáticamente. Selecciona el mensaje completo y cópialo manualmente.', input: 'textarea', inputValue: mensaje, inputAttributes: { readonly: 'readonly' }, icon: 'warning', confirmButtonText: 'Cerrar' });
            }
        }
    } catch (error) {
        await mostrarErrores(error.response?.data?.errors ?? { cliente: error.response?.data?.message }, 'No se pudo generar el acceso');
    } finally {
        generandoAcceso.value = false;
    }
};
const copiarIngreso = async (proposito) => {
    const datos = datosProposito(proposito);
    const url = window.location.origin + route('login', {}, false);
    const mensaje = datos.ingreso(url, props.portal.email_acceso);
    try {
        await copiarTexto(mensaje);
        await Swal.fire({ title: `Mensaje para ${datos.nombre} copiado`, text: 'Ya puedes enviarlo al cliente.', icon: 'success', timer: 1700, showConfirmButton: false });
    } catch (_) {
        await Swal.fire({ title: `Copia el mensaje para ${datos.nombre}`, input: 'textarea', inputValue: mensaje, inputAttributes: { readonly: 'readonly' }, icon: 'info', confirmButtonText: 'Cerrar' });
    }
};
</script>

<template>
    <Head :title="`Cliente · ${clienteVisible.nombre || clienteVisible.telefono || clienteVisible.id}`" />
    <LayoutPageHeader>
        <template #titulo-pagina>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div><h2 class="text-xl font-semibold leading-tight text-gray-800">👤 {{ clienteVisible.nombre || 'Cliente sin nombre' }}</h2><p class="mt-1 text-sm text-gray-500">Ficha e historial del cliente #{{ clienteVisible.id }}</p></div>
                <div class="flex flex-col gap-2 sm:flex-row"><PrimaryButton v-if="puedeEditar" type="button" class="w-full justify-center sm:w-auto" @click="editando = true"><i class="fa-solid fa-user-pen mr-2"></i>Editar datos</PrimaryButton><Link :href="route('clientes.index')"><SecondaryButton type="button" class="w-full justify-center sm:w-auto"><i class="fa-solid fa-arrow-left mr-2"></i>Volver</SecondaryButton></Link></div>
            </div>
        </template>
        <template #contenido-pagina>
            <div class="space-y-6">
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-2xl border border-blue-100 bg-blue-50 p-5"><p class="text-sm font-semibold text-blue-700"><i class="fa-solid fa-box mr-2"></i>Pedidos</p><p class="mt-2 text-2xl font-bold text-blue-900">{{ resumen.total_pedidos }}</p></div>
                    <div class="rounded-2xl border border-green-100 bg-green-50 p-5"><p class="text-sm font-semibold text-green-700"><i class="fa-solid fa-cart-shopping mr-2"></i>Ventas</p><p class="mt-2 text-2xl font-bold text-green-900">{{ resumen.total_ventas }}</p></div>
                    <div class="rounded-2xl border border-red-100 bg-red-50 p-5"><p class="text-sm font-semibold text-red-700"><i class="fa-solid fa-gamepad mr-2"></i>Juegos</p><p class="mt-2 text-2xl font-bold text-red-900">{{ resumen.total_juegos }}</p></div>
                    <div class="rounded-2xl border border-amber-100 bg-amber-50 p-5"><p class="text-sm font-semibold text-amber-700"><i class="fa-solid fa-coins mr-2"></i>Total en pedidos</p><p class="mt-2 text-2xl font-bold text-amber-900">{{ dinero(resumen.total_comprado) }}</p></div>
                </div>

                <SectionCard title="Datos del cliente" description="Información de contacto utilizada en sus pedidos." icon="fa-solid fa-address-card text-blue-500">
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <div class="rounded-xl bg-gray-50 p-4"><p class="text-xs font-bold uppercase text-gray-500">Nombre</p><p class="mt-2 font-semibold text-gray-900">{{ clienteVisible.nombre || 'Sin registrar' }}</p></div>
                        <div class="rounded-xl bg-gray-50 p-4"><p class="text-xs font-bold uppercase text-gray-500">Teléfono</p><p class="mt-2 font-semibold text-gray-900">{{ clienteVisible.telefono ? `+${clienteVisible.codigo_pais || ''} ${clienteVisible.telefono}` : 'Sin registrar' }}</p></div>
                        <div class="rounded-xl bg-gray-50 p-4"><p class="text-xs font-bold uppercase text-gray-500">Instagram</p><p class="mt-2 font-semibold text-gray-900">{{ clienteVisible.usuario ? `@${clienteVisible.usuario}` : 'Sin registrar' }}</p></div>
                        <div class="rounded-xl bg-gray-50 p-4"><p class="text-xs font-bold uppercase text-gray-500">Correo</p><p class="mt-2 break-all font-semibold text-gray-900">{{ clienteVisible.email || 'Sin registrar' }}</p></div>
                        <div class="rounded-xl bg-gray-50 p-4 md:col-span-2 xl:col-span-4"><p class="text-xs font-bold uppercase text-gray-500">Notas</p><p class="mt-2 whitespace-pre-line text-gray-800">{{ clienteVisible.notas || 'Sin notas' }}</p></div>
                    </div>
                </SectionCard>

                <SectionCard title="Accesos del portal" description="Elige el motivo del envío para compartir instrucciones claras con el cliente." icon="fa-solid fa-shield-halved text-purple-500">
                    <div class="mb-4 rounded-xl border p-4" :class="portal.activo ? 'border-green-200 bg-green-50' : 'border-purple-200 bg-purple-50'">
                        <p class="font-black" :class="portal.activo ? 'text-green-900' : 'text-purple-900'"><i class="mr-2" :class="portal.activo ? 'fa-solid fa-circle-check' : 'fa-solid fa-link'"></i>{{ portal.activo ? 'Cuenta del portal activa' : 'Cuenta del portal sin activar' }}</p>
                        <p class="mt-1 text-sm" :class="portal.activo ? 'text-green-700' : 'text-purple-700'">{{ portal.activo ? `El cliente ingresa con ${portal.email_acceso}. Los botones copiarán el mensaje adecuado.` : 'Cada opción genera un enlace privado de activación con instrucciones distintas.' }}</p>
                        <p class="mt-2 text-xs text-gray-500">Compras históricas vinculadas: {{ portal.ventas_historicas }}</p>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2">
                        <article class="flex flex-col justify-between rounded-2xl border border-blue-200 bg-blue-50 p-5">
                            <div>
                                <p class="font-black text-blue-900"><i class="fa-solid fa-download mr-2"></i>Instalar un juego</p>
                                <p class="mt-2 text-sm text-blue-800">Indica cómo entrar a “Mis juegos”, seguir el video de instalación y subir la evidencia para conservar la garantía.</p>
                            </div>
                            <PrimaryButton v-if="portal.activo" type="button" class="mt-4 w-full justify-center" @click="copiarIngreso('instalacion')"><i class="fa-solid fa-copy mr-2"></i>Copiar mensaje para instalar</PrimaryButton>
                            <PrimaryButton v-else-if="puedeEditar" type="button" class="mt-4 w-full justify-center" :disabled="generandoAcceso" @click="generarAcceso('instalacion')"><i class="fa-solid fa-link mr-2"></i>{{ generandoAcceso ? 'Generando…' : 'Generar enlace para instalar' }}</PrimaryButton>
                        </article>

                        <article class="flex flex-col justify-between rounded-2xl border border-amber-200 bg-amber-50 p-5">
                            <div>
                                <p class="font-black text-amber-900"><i class="fa-solid fa-lock-open mr-2"></i>Quitar candado u organizar</p>
                                <p class="mt-2 text-sm text-amber-800">Lleva al cliente a “No funciona o tiene candado”, donde encontrará el video y podrá generar el código si lo necesita.</p>
                            </div>
                            <SecondaryButton v-if="portal.activo" type="button" class="mt-4 w-full justify-center" @click="copiarIngreso('candado')"><i class="fa-solid fa-copy mr-2"></i>Copiar mensaje para candado</SecondaryButton>
                            <SecondaryButton v-else-if="puedeEditar" type="button" class="mt-4 w-full justify-center" :disabled="generandoAcceso" @click="generarAcceso('candado')"><i class="fa-solid fa-link mr-2"></i>{{ generandoAcceso ? 'Generando…' : 'Generar enlace para candado' }}</SecondaryButton>
                        </article>
                    </div>
                    <p v-if="!portal.activo && !puedeEditar" class="mt-4 text-sm text-purple-700">Necesitas permiso para generar el acceso del cliente.</p>
                </SectionCard>

                <SectionCard title="Juegos comprados" description="Juegos de pedidos y ventas históricas de este cliente." icon="fa-solid fa-gamepad text-red-500">
                    <div v-if="juegos?.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                        <button
                            v-for="item in juegos"
                            :key="item.clave"
                            type="button"
                            class="overflow-hidden rounded-2xl border border-gray-200 bg-white text-left shadow-sm transition hover:-translate-y-0.5 hover:border-red-300 hover:shadow-md"
                            @click="abrirJuego(item)"
                        >
                            <div class="relative aspect-[3/4] bg-gray-100">
                                <img v-if="item.imagen" :src="item.imagen" :alt="item.juego" class="h-full w-full object-cover" />
                                <div v-else class="flex h-full items-center justify-center text-3xl">🎮</div>
                                <span class="absolute left-2 top-2 rounded-md bg-black/70 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ item.consola || '—' }}</span>
                                <span class="absolute right-2 top-2 inline-flex items-center rounded-md px-1.5 py-0.5 text-[10px] font-bold" :class="garantiaColorTarjeta(item.garantia_estado)">
                                    <i class="fa-solid fa-shield-halved mr-1 text-[9px]"></i>{{ garantiaTexto(item.garantia_estado) }}
                                </span>
                                <span v-if="totalSolicitudes(item)" class="absolute bottom-2 right-2 rounded-md bg-amber-400 px-1.5 py-0.5 text-[10px] font-bold text-slate-900">{{ totalSolicitudes(item) }} código(s)</span>
                            </div>
                            <div class="p-3">
                                <h3 class="line-clamp-2 text-sm font-bold leading-4 text-gray-900">{{ item.juego }}</h3>
                                <p class="mt-1 text-xs text-gray-500">{{ item.tipo_cuenta }}<span v-if="item.cantidad > 1"> · x{{ item.cantidad }}</span></p>
                                <p class="mt-1 text-xs font-semibold text-gray-600">{{ item.origen_texto }}</p>
                                <p class="text-[11px] text-gray-400">{{ fechaCorta(item.fecha) }}</p>
                            </div>
                        </button>
                    </div>
                    <p v-else class="rounded-xl border border-dashed border-gray-200 px-4 py-10 text-center text-sm text-gray-500">
                        <i class="fa-solid fa-gamepad mr-2"></i>Este cliente todavía no tiene juegos comprados.
                    </p>
                </SectionCard>

                <SectionCard title="Historial de pedidos" description="Pedidos registrados para este cliente." icon="fa-solid fa-clock-rotate-left text-red-500">
                    <div class="overflow-x-auto rounded-lg shadow">
                        <table class="min-w-full border border-gray-200 text-sm">
                            <thead><tr class="border-b bg-gray-100"><th class="px-4 py-3 text-left">Pedido</th><th class="px-4 py-3 text-left">Total</th><th class="px-4 py-3 text-left">Finanzas</th><th class="px-4 py-3 text-left">Entrega</th><th class="px-4 py-3 text-left">Estado</th><th class="sticky right-0 z-10 bg-gray-100 px-4 py-3 text-center">Acción</th></tr></thead>
                            <tbody>
                                <tr v-for="pedido in pedidos.data" :key="pedido.id" class="border-b hover:bg-gray-50"><td class="px-4 py-3"><p class="font-bold text-gray-900">{{ pedido.codigo }}</p><p class="mt-1 text-xs text-gray-500">{{ fechaHora(pedido.created_at) }}</p></td><td class="px-4 py-3"><p class="font-bold text-green-800">{{ dinero(pedido.total, pedido.moneda) }}</p><p class="mt-1 text-xs text-gray-500">Pagado: {{ dinero(pedido.total_pagado, pedido.moneda) }}</p></td><td class="px-4 py-3"><span class="inline-flex rounded-lg px-3 py-1 text-xs font-bold" :class="color(pedido.estado_financiero)">{{ etiqueta(pedido.estado_financiero) }}</span></td><td class="px-4 py-3"><span class="inline-flex rounded-lg px-3 py-1 text-xs font-bold" :class="color(pedido.estado_entrega)">{{ etiqueta(pedido.estado_entrega) }}</span></td><td class="px-4 py-3"><span class="inline-flex rounded-lg px-3 py-1 text-xs font-bold" :class="color(pedido.estado)">{{ etiqueta(pedido.estado) }}</span></td><td class="sticky right-0 bg-white px-4 py-3 text-center"><Link :href="route('pedidos.show', pedido.id)"><SecondaryButton type="button" class="h-9 w-9 justify-center" title="Ver pedido"><i class="fa-solid fa-eye"></i></SecondaryButton></Link></td></tr>
                                <tr v-if="!pedidos.data.length"><td colspan="6" class="px-4 py-12 text-center text-gray-500"><i class="fa-solid fa-box-open mr-2"></i>Este cliente todavía no tiene pedidos.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <Pagination :links="pedidos.links" />
                </SectionCard>
            </div>
            <ClienteFormModal :show="editando" :cliente="clienteVisible" @close="editando = false" @updated="clienteActualizado" />
            <Modal :show="Boolean(juegoSeleccionado)" max-width="2xl" @close="cerrarJuego">
                <div v-if="juegoSeleccionado" class="p-6">
                    <div class="mb-5 flex items-start justify-between gap-4 border-b border-gray-100 pb-4">
                        <div class="flex min-w-0 items-start gap-4">
                            <img v-if="juegoSeleccionado.imagen" :src="juegoSeleccionado.imagen" :alt="juegoSeleccionado.juego" class="h-20 w-16 shrink-0 rounded-xl object-cover" />
                            <div class="min-w-0">
                                <p class="text-xs font-bold uppercase tracking-wide text-red-600">Datos del juego</p>
                                <h2 class="mt-1 text-lg font-black text-gray-900">{{ juegoSeleccionado.juego }}</h2>
                                <p class="mt-1 text-sm text-gray-500">{{ juegoSeleccionado.tipo_cuenta }} · {{ juegoSeleccionado.consola }} · {{ juegoSeleccionado.origen_texto }}</p>
                                <span class="mt-2 inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-bold" :class="garantiaColor(juegoSeleccionado.garantia_estado)">
                                    <i class="fa-solid fa-shield-halved mr-1"></i>{{ garantiaTexto(juegoSeleccionado.garantia_estado) }}
                                </span>
                            </div>
                        </div>
                        <button type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-gray-500 hover:bg-gray-100" @click="cerrarJuego">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>

                    <div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-xl bg-gray-50 p-3"><p class="text-[11px] font-bold uppercase text-gray-500">Origen</p><p class="mt-1 text-sm font-semibold">{{ juegoSeleccionado.origen_texto }}</p></div>
                        <div class="rounded-xl bg-gray-50 p-3"><p class="text-[11px] font-bold uppercase text-gray-500">Fecha</p><p class="mt-1 text-sm font-semibold">{{ fechaCorta(juegoSeleccionado.fecha) }}</p></div>
                        <div class="rounded-xl bg-gray-50 p-3"><p class="text-[11px] font-bold uppercase text-gray-500">Estado</p><p class="mt-1 text-sm font-semibold capitalize">{{ etiqueta(juegoSeleccionado.estado) }}</p></div>
                        <div class="rounded-xl bg-gray-50 p-3"><p class="text-[11px] font-bold uppercase text-gray-500">Cantidad</p><p class="mt-1 text-sm font-semibold">{{ juegoSeleccionado.cantidad }}</p></div>
                    </div>

                    <div v-if="juegoSeleccionado.cuentas?.length" class="space-y-3">
                        <div v-for="(cuenta, indice) in juegoSeleccionado.cuentas" :key="indice" class="rounded-2xl border border-gray-200 p-4">
                            <div class="mb-3 flex items-center justify-between gap-2">
                                <p v-if="juegoSeleccionado.cuentas.length > 1" class="text-xs font-bold uppercase text-gray-500">Cuenta {{ indice + 1 }}</p>
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-bold" :class="garantiaColor(cuenta.garantia_estado)">
                                    <i class="fa-solid fa-shield-halved mr-1"></i>{{ garantiaTexto(cuenta.garantia_estado) }}
                                </span>
                            </div>
                            <div class="space-y-3">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-[11px] font-bold uppercase text-gray-500">Usuario</p>
                                        <p class="mt-1 break-all font-semibold text-gray-900">{{ cuenta.usuario || 'No disponible' }}</p>
                                        <span v-if="cuenta.suspendido" class="mt-1 inline-flex items-center rounded-full bg-orange-100 px-2 py-0.5 text-[11px] font-bold text-orange-800">
                                            <i class="fa-solid fa-ban mr-1"></i>Correo suspendido
                                        </span>
                                    </div>
                                    <SecondaryButton v-if="cuenta.usuario" type="button" class="shrink-0" @click="copiarDato(cuenta.usuario, 'Usuario')">Copiar</SecondaryButton>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0"><p class="text-[11px] font-bold uppercase text-gray-500">Contraseña</p><p class="mt-1 break-all font-semibold text-gray-900">{{ cuenta.contrasena || 'No disponible' }}</p></div>
                                    <SecondaryButton v-if="cuenta.contrasena" type="button" class="shrink-0" @click="copiarDato(cuenta.contrasena, 'Contraseña')">Copiar</SecondaryButton>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0"><p class="text-[11px] font-bold uppercase text-gray-500">Código de instalación</p><p class="mt-1 break-all font-semibold text-gray-900">{{ cuenta.codigo || 'No disponible' }}</p></div>
                                    <SecondaryButton v-if="cuenta.codigo" type="button" class="shrink-0" @click="copiarDato(cuenta.codigo, 'Código')">Copiar</SecondaryButton>
                                </div>
                                <div v-if="codigoDeCuenta(cuenta)" class="flex items-center justify-between gap-3 rounded-xl border border-green-200 bg-green-50 p-3">
                                    <div class="min-w-0">
                                        <p class="text-[11px] font-bold uppercase text-green-700">Código generado</p>
                                        <p class="mt-1 font-mono text-xl font-black tracking-wide text-gray-900">{{ codigoDeCuenta(cuenta).codigo }}</p>
                                        <p v-if="codigoDeCuenta(cuenta).ultimo" class="mt-1 text-xs font-semibold text-amber-700">Ya no quedan más códigos. Notificar al administrador.</p>
                                    </div>
                                    <SecondaryButton type="button" class="shrink-0" @click="copiarDato(textoCodigo(codigoDeCuenta(cuenta).codigo), 'Código')">Copiar</SecondaryButton>
                                </div>
                                <div v-if="puedeGenerarCodigo && cuenta.usuario" class="pt-1">
                                    <PrimaryButton type="button" :disabled="generandoCodigo" @click="generarCodigoCuenta(cuenta)">
                                        <i class="fa-solid fa-key mr-2"></i>{{ generandoCodigo ? 'Generando…' : 'Generar código' }}
                                    </PrimaryButton>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p v-else class="rounded-xl border border-dashed border-gray-200 px-4 py-6 text-center text-sm text-gray-500">
                        Todavía no se ha generado la cuenta de este juego.
                    </p>

                    <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4">
                        <p class="text-sm font-black text-amber-900"><i class="fa-solid fa-key mr-2"></i>Códigos pedidos en el portal</p>
                        <p class="mt-1 text-xs text-amber-800">{{ totalSolicitudes(juegoSeleccionado) ? `Ha pedido ${totalSolicitudes(juegoSeleccionado)} código(s) de verificación.` : 'No ha pedido códigos de verificación para este juego.' }}</p>
                        <div v-if="solicitudesJuego(juegoSeleccionado).length" class="mt-3 space-y-2">
                            <div v-for="(solicitud, indice) in solicitudesJuego(juegoSeleccionado)" :key="indice" class="flex items-center justify-between gap-3 rounded-xl bg-white px-3 py-2">
                                <div>
                                    <p class="font-mono text-sm font-bold text-gray-900">{{ solicitud.codigo }}</p>
                                    <p class="text-[11px] text-gray-500">{{ fechaHora(solicitud.fecha) }}</p>
                                </div>
                                <SecondaryButton type="button" class="shrink-0" @click="copiarDato(solicitud.codigo, 'Código')">Copiar</SecondaryButton>
                            </div>
                        </div>
                    </div>

                    <div v-if="juegoSeleccionado.pedido_id" class="mt-5 flex justify-end">
                        <Link :href="route('pedidos.show', juegoSeleccionado.pedido_id)">
                            <SecondaryButton type="button">Ver pedido</SecondaryButton>
                        </Link>
                    </div>
                </div>
            </Modal>
        </template>
    </LayoutPageHeader>
</template>
