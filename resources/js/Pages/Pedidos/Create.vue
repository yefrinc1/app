<script setup>
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import JuegoCatalogoInput from '@/Components/JuegoCatalogoInput.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import LayoutPageHeader from '@/Layouts/LayoutPageHeader.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import { confirmarOperacion, mostrarAdvertencia, mostrarCarga, mostrarErrores, mostrarRespuesta } from '@/Utils/alertas';
import FileInput from './Components/FileInput.vue';
import FormSelect from './Components/FormSelect.vue';
import FormTextarea from './Components/FormTextarea.vue';
import SectionCard from './Components/SectionCard.vue';
import ClienteFormModal from '@/Pages/Clientes/Components/ClienteFormModal.vue';

const props = defineProps({ canales: Array, metodosPago: Array, puedeEditarClientes: Boolean, accesosRapidos: { type: Array, default: () => [] } });
const modoCliente = ref('existente');
const busquedaCliente = ref('');
const clientes = ref([]);
const buscando = ref(false);
const clienteSeleccionado = ref(null);
const editandoCliente = ref(false);
let temporizador;
const detalleVacio = () => ({ juego: '', tipo_cuenta: '', consola: '', cantidad: 1, precio_unitario: '', descuento: 0, observaciones: '', consolas: { ps4: true, ps5: true } });
const fechaHoraLocal = () => { const fecha = new Date(); fecha.setMinutes(fecha.getMinutes() - fecha.getTimezoneOffset()); return fecha.toISOString().slice(0, 16); };
const pagoVacio = () => ({ metodo_pago: '', valor_bruto: '', fecha_pago: fechaHoraLocal(), referencia: '', comprobante: null, observaciones: '' });
const form = useForm({
    cliente_id: null, cliente_nuevo: { nombre: '', codigo_pais: '57', telefono: '', usuario: '', email: '', notas: '' },
    canal_venta: 'whatsapp', moneda: 'COP', descuento: 0, observaciones: '', detalles: [detalleVacio()], pagos: [],
});
watch(busquedaCliente, (valor) => {
    clearTimeout(temporizador);
    if (valor.trim().length < 2) { clientes.value = []; return; }
    temporizador = setTimeout(async () => {
        buscando.value = true;
        try { const { data } = await axios.get(route('clientes.buscar'), { params: { q: valor } }); clientes.value = data; }
        finally { buscando.value = false; }
    }, 350);
});
watch(modoCliente, (modo) => {
    if (modo === 'existente') form.cliente_nuevo = { nombre: '', codigo_pais: '57', telefono: '', usuario: '', email: '', notas: '' };
    else { form.cliente_id = null; clienteSeleccionado.value = null; }
});
const seleccionarCliente = (cliente) => { form.cliente_id = cliente.id; clienteSeleccionado.value = cliente; busquedaCliente.value = ''; clientes.value = []; };
const sinResultadosCliente = computed(() => modoCliente.value === 'existente' && !clienteSeleccionado.value && !buscando.value && busquedaCliente.value.trim().length >= 2 && !clientes.value.length);
const CODIGOS_PAIS = ['1684', '1264', '1268', '1242', '1246', '1441', '1284', '1345', '1767', '1809', '1829', '1849', '1473', '1671', '1876', '1664', '1787', '1939', '1869', '1758', '1784', '1868', '1649', '1340', '998', '996', '995', '994', '993', '992', '977', '976', '975', '974', '973', '972', '971', '970', '968', '967', '966', '965', '964', '963', '962', '961', '960', '886', '880', '856', '855', '853', '852', '850', '692', '691', '690', '689', '688', '687', '686', '685', '683', '682', '681', '680', '679', '678', '677', '676', '675', '674', '673', '672', '670', '599', '598', '597', '595', '594', '593', '592', '591', '590', '509', '508', '507', '506', '505', '504', '503', '502', '501', '500', '423', '421', '420', '389', '387', '386', '385', '383', '382', '381', '380', '378', '377', '376', '375', '374', '373', '372', '371', '370', '359', '358', '357', '356', '355', '354', '353', '352', '351', '350', '299', '298', '297', '291', '290', '269', '268', '267', '266', '265', '264', '263', '262', '261', '260', '258', '257', '256', '255', '254', '253', '252', '251', '250', '249', '248', '246', '245', '244', '243', '242', '241', '240', '239', '238', '237', '236', '235', '234', '233', '232', '231', '230', '229', '228', '227', '226', '225', '224', '223', '222', '221', '220', '218', '216', '213', '212', '211', '98', '95', '94', '93', '92', '91', '90', '86', '84', '82', '81', '66', '65', '64', '63', '62', '61', '60', '58', '57', '56', '55', '54', '53', '52', '51', '49', '48', '47', '46', '45', '44', '43', '41', '40', '39', '36', '34', '33', '32', '31', '30', '27', '20', '7', '1'];
const separarTelefono = (texto) => {
    const limpio = String(texto || '').replace(/[\p{Cf}]+/gu, '').trim();
    const internacional = /^\s*(\+|00)/.test(limpio);
    let numeros = limpio.replace(/\D/g, '');
    if (numeros.startsWith('00')) numeros = numeros.slice(2);

    for (const codigo of CODIGOS_PAIS) {
        if (!numeros.startsWith(codigo)) continue;
        const telefono = numeros.slice(codigo.length);
        const localValido = telefono.length >= 6 && telefono.length <= 12;
        const colombiano = codigo === '57' && telefono.length === 10;
        if (localValido && (internacional || colombiano || numeros.length > 10)) {
            return { codigo_pais: codigo, telefono };
        }
    }

    return { codigo_pais: '57', telefono: numeros };
};
const crearClienteDesdeBusqueda = () => {
    const texto = String(busquedaCliente.value || '').replace(/[\p{Cf}]+/gu, '').trim();
    const nuevo = { nombre: '', codigo_pais: '57', telefono: '', usuario: '', email: '', notas: '' };
    if (/^\+?[\d\s\-().]+$/.test(texto) && /\d/.test(texto) && !/[A-Za-zÁÉÍÓÚÜÑáéíóúüñ]/.test(texto)) {
        Object.assign(nuevo, separarTelefono(texto));
    } else {
        nuevo.usuario = texto.replace(/^@+/, '');
    }
    modoCliente.value = 'nuevo';
    form.cliente_nuevo = nuevo;
    busquedaCliente.value = '';
    clientes.value = [];
};
const clienteIncompleto = computed(() => clienteSeleccionado.value && (!clienteSeleccionado.value.nombre || (!clienteSeleccionado.value.email && !clienteSeleccionado.value.usuario)));
const clienteActualizado = (cliente) => { clienteSeleccionado.value = { ...clienteSeleccionado.value, ...cliente }; };
const subtotalDetalles = computed(() => form.detalles.reduce((total, item) => total + Math.max(0, (Number(item.precio_unitario || 0) * Number(item.cantidad || 0)) - Number(item.descuento || 0)), 0));
const total = computed(() => Math.max(0, subtotalDetalles.value - Number(form.descuento || 0)));
const pagosRegistrados = computed(() => form.pagos.reduce((suma, pago) => suma + Number(pago.valor_bruto || 0), 0));
const ingresarEntero = (evento, objeto, campo) => {
    const valor = evento.target.value.replace(/[^0-9]/g, '');
    evento.target.value = valor;
    objeto[campo] = valor;
};
const agregarDetalle = () => form.detalles.push(detalleVacio());
const quitarDetalle = (indice) => form.detalles.length > 1 && form.detalles.splice(indice, 1);
const aplicarConsolas = (juego, detalle) => {
    const consola = String(juego?.consola || '').toUpperCase();
    const ps4 = consola.includes('PS4');
    const ps5 = consola.includes('PS5');
    detalle.consolas = ps4 || ps5 ? { ps4, ps5 } : { ps4: true, ps5: true };

    if (ps4 && !ps5) detalle.consola = 'PS4';
    else if (ps5 && !ps4) detalle.consola = 'PS5';
    else if (!detalle.consolas[detalle.consola?.toLowerCase()]) detalle.consola = '';
};
const seleccionarAccesoRapido = (producto) => {
    let detalle = form.detalles.find((item) => !String(item.juego || '').trim());
    if (!detalle) {
        detalle = detalleVacio();
        form.detalles.push(detalle);
    }

    detalle.juego = producto.nombre;
    detalle.tipo_cuenta = 'Primaria';
    detalle.cantidad = 1;
    detalle.precio_unitario = String(producto.precio);
    detalle.descuento = 0;
    aplicarConsolas(producto, detalle);
    detalle.consola = 'PS5';
};
const agregarPago = () => form.pagos.push(pagoVacio());
const quitarPago = (indice) => form.pagos.splice(indice, 1);
const cargarArchivo = (evento, indice) => { form.pagos[indice].comprobante = evento.target.files[0] ?? null; };
const dinero = (valor) => new Intl.NumberFormat('es-CO', { style: 'currency', currency: form.moneda, maximumFractionDigits: 0 }).format(valor || 0);
const guardar = async () => {
    const pagoSinComprobante = form.pagos.findIndex((pago) => pago.metodo_pago && !pago.comprobante);
    if (pagoSinComprobante !== -1) {
        await mostrarAdvertencia('Falta el comprobante', `Adjunta el comprobante del pago ${pagoSinComprobante + 1} o elimina ese pago para crear el pedido sin método de pago.`);
        return;
    }
    const confirmado = await confirmarOperacion({ titulo: '¿Crear este pedido?', texto: `Se registrará un pedido por ${dinero(total.value)} con ${form.detalles.length} juego(s).`, confirmButtonText: 'Sí, crear pedido' });
    if (!confirmado) return;
    form.post(route('pedidos.store'), {
        forceFormData: true, preserveScroll: true,
        onStart: () => mostrarCarga('Creando pedido…', 'Guardando cliente, juegos, pagos y comprobantes.'),
        onSuccess: (page) => mostrarRespuesta(page, 'Pedido creado correctamente.'),
        onError: (errores) => mostrarErrores(errores, 'No se pudo crear el pedido'),
    });
};
</script>

<template>
    <Head title="➕ Crear pedido" />
    <LayoutPageHeader>
        <template #titulo-pagina>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">➕ Crear pedido</h2>
                <Link :href="route('pedidos.index')"><SecondaryButton type="button" class="w-full justify-center sm:w-auto"><i class="fa-solid fa-arrow-left mr-2"></i>Volver</SecondaryButton></Link>
            </div>
        </template>
        <template #contenido-pagina>
            <form class="space-y-6" @submit.prevent="guardar">
                <SectionCard title="1. Información del cliente" description="Busca un cliente existente o registra sus datos sin salir del pedido." icon="fa-solid fa-user text-blue-500">
                    <template #actions>
                        <div class="grid grid-cols-2 gap-2 rounded-xl border border-gray-100 bg-gray-50 p-2">
                            <button type="button" class="rounded-lg border p-3 text-left transition hover:shadow" :class="modoCliente === 'existente' ? 'border-red-500 bg-red-50 ring-2 ring-red-500/20' : 'border-gray-200 bg-white'" @click="modoCliente = 'existente'"><i class="fa-solid fa-magnifying-glass mr-2 text-red-600"></i><span class="text-sm font-bold">Existente</span></button>
                            <button type="button" class="rounded-lg border p-3 text-left transition hover:shadow" :class="modoCliente === 'nuevo' ? 'border-red-500 bg-red-50 ring-2 ring-red-500/20' : 'border-gray-200 bg-white'" @click="modoCliente = 'nuevo'"><i class="fa-solid fa-user-plus mr-2 text-red-600"></i><span class="text-sm font-bold">Nuevo</span></button>
                        </div>
                    </template>
                    <div v-if="modoCliente === 'existente'">
                        <div v-if="clienteSeleccionado" class="rounded-xl border border-green-200 bg-green-50 p-4">
                            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><p class="font-bold text-green-900"><i class="fa-solid fa-circle-check mr-2"></i>{{ clienteSeleccionado.nombre || clienteSeleccionado.usuario || clienteSeleccionado.telefono }}</p><span v-if="clienteIncompleto" class="rounded-full bg-amber-100 px-2 py-1 text-xs font-bold text-amber-800"><i class="fa-solid fa-triangle-exclamation mr-1"></i>Datos incompletos</span></div><div class="mt-2 grid gap-1 text-sm text-green-800 sm:grid-cols-2"><p><i class="fa-solid fa-phone mr-2"></i>{{ clienteSeleccionado.telefono ? `+${clienteSeleccionado.codigo_pais || ''} ${clienteSeleccionado.telefono}` : 'Sin teléfono' }}</p><p><i class="fa-brands fa-instagram mr-2"></i>{{ clienteSeleccionado.usuario ? `@${clienteSeleccionado.usuario}` : 'Sin Instagram' }}</p><p><i class="fa-solid fa-envelope mr-2"></i>{{ clienteSeleccionado.email || 'Sin correo' }}</p></div></div>
                                <div class="flex shrink-0 flex-col gap-2 sm:flex-row"><PrimaryButton v-if="props.puedeEditarClientes" type="button" class="w-full justify-center sm:w-auto" @click="editandoCliente = true"><i class="fa-solid fa-user-pen mr-2"></i>Editar datos</PrimaryButton><SecondaryButton type="button" class="w-full justify-center sm:w-auto" @click="form.cliente_id = null; clienteSeleccionado = null">Cambiar cliente</SecondaryButton></div>
                            </div>
                        </div>
                        <div v-else class="relative">
                            <InputLabel for="buscar-cliente" value="Buscar cliente" />
                            <TextInput id="buscar-cliente" v-model="busquedaCliente" class="mt-1 block w-full" placeholder="Nombre, teléfono, Instagram o correo..." autocomplete="off" />
                            <p v-if="buscando" class="mt-2 text-sm font-semibold text-gray-500"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Buscando...</p>
                            <div v-if="clientes.length" class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-md border border-gray-300 bg-white shadow-md">
                                <button v-for="cliente in clientes" :key="cliente.id" type="button" class="block w-full border-b p-3 text-left text-sm hover:bg-gray-100" @click="seleccionarCliente(cliente)"><span class="block font-bold text-gray-900"><i class="fa-solid fa-user mr-2 text-blue-500"></i>{{ cliente.nombre || cliente.usuario || cliente.telefono }}</span><span class="mt-1 block text-gray-500">{{ cliente.telefono }} · {{ cliente.email || cliente.usuario }}</span></button>
                            </div>
                            <div v-if="sinResultadosCliente" class="mt-3 rounded-xl border border-dashed border-amber-300 bg-amber-50 p-4">
                                <p class="text-sm font-semibold text-amber-900">No se encontró un cliente con “{{ busquedaCliente }}”.</p>
                                <PrimaryButton type="button" class="mt-3 w-full justify-center sm:w-auto" @click="crearClienteDesdeBusqueda">
                                    <i class="fa-solid fa-user-plus mr-2"></i>Nuevo cliente
                                </PrimaryButton>
                            </div>
                            <InputError class="mt-2" :message="form.errors.cliente_id" />
                        </div>
                    </div>
                    <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <div><InputLabel for="cliente-nombre" value="Nombre" /><TextInput id="cliente-nombre" v-model="form.cliente_nuevo.nombre" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors['cliente_nuevo.nombre']" /></div>
                        <div class="min-w-0">
                            <InputLabel for="cliente-telefono" value="Teléfono" />
                            <div class="mt-1 flex min-w-0">
                                <div class="w-20 shrink-0">
                                    <TextInput id="cliente-pais" v-model="form.cliente_nuevo.codigo_pais" class="rounded-r-none px-2 text-center" maxlength="5" placeholder="57" inputmode="numeric" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <TextInput id="cliente-telefono" v-model="form.cliente_nuevo.telefono" class="rounded-l-none" placeholder="3001234567" inputmode="tel" />
                                </div>
                            </div>
                            <InputError class="mt-2" :message="form.errors['cliente_nuevo.telefono']" />
                        </div>
                        <div><InputLabel for="cliente-instagram" value="Instagram" /><TextInput id="cliente-instagram" v-model="form.cliente_nuevo.usuario" class="mt-1 block w-full" placeholder="@usuario" /></div>
                        <div><InputLabel for="cliente-email" value="Correo" /><TextInput id="cliente-email" v-model="form.cliente_nuevo.email" type="email" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors['cliente_nuevo.email']" /></div>
                        <div class="md:col-span-2"><InputLabel for="cliente-notas" value="Notas" /><TextInput id="cliente-notas" v-model="form.cliente_nuevo.notas" class="mt-1 block w-full" placeholder="Información adicional del cliente" /></div>
                    </div>
                </SectionCard>

                <SectionCard title="2. Juegos solicitados" description="Agrega cada juego con su licencia, consola, cantidad y precio." icon="fa-solid fa-gamepad text-blue-500">
                    <template #actions><PrimaryButton type="button" class="w-full justify-center sm:w-auto" @click="agregarDetalle"><i class="fa-solid fa-plus mr-2"></i>Agregar juego</PrimaryButton></template>
                    <div v-if="accesosRapidos.length" class="mb-5 rounded-2xl border border-purple-100 bg-gradient-to-r from-purple-50 via-white to-red-50 p-4">
                        <div class="mb-3">
                            <p class="text-sm font-black text-gray-900"><i class="fa-solid fa-bolt mr-2 text-amber-500"></i>Selección rápida</p>
                            <p class="mt-1 text-xs text-gray-500">Agrega el juego como cuenta Primaria para PS5 con un solo clic.</p>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2 lg:max-w-2xl">
                            <button v-for="producto in accesosRapidos" :key="producto.id" type="button" class="group flex items-center gap-3 rounded-xl border border-gray-200 bg-white p-3 text-left shadow-sm transition hover:-translate-y-0.5 hover:border-red-300 hover:shadow-md" @click="seleccionarAccesoRapido(producto)">
                                <div class="h-16 w-16 shrink-0 overflow-hidden rounded-xl border border-gray-100 bg-gray-50">
                                    <img v-if="producto.url_imagen" :src="producto.url_imagen" :alt="producto.nombre_corto" class="h-full w-full object-cover" />
                                    <div v-else class="flex h-full items-center justify-center text-red-400"><i class="fa-solid fa-gamepad text-xl"></i></div>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-black text-gray-900 group-hover:text-red-700">{{ producto.nombre_corto }}</p>
                                    <p class="mt-1 text-xs font-bold text-purple-700">Primaria · PS5</p>
                                    <p class="mt-1 text-sm font-black text-green-700">{{ dinero(producto.precio) }}</p>
                                </div>
                                <i class="fa-solid fa-plus-circle text-xl text-red-500"></i>
                            </button>
                        </div>
                    </div>
                    <div class="space-y-4">
                        <article v-for="(detalle, indice) in form.detalles" :key="indice" class="rounded-xl border border-gray-100 bg-gray-50 p-4">
                            <div class="mb-4 flex items-center justify-between"><h3 class="font-bold text-gray-900"><span class="mr-2 rounded-full bg-gray-200 px-2 py-1 text-xs">#{{ indice + 1 }}</span>{{ detalle.juego || 'Nuevo juego' }}</h3><DangerButton v-if="form.detalles.length > 1" type="button" class="h-8 w-8 justify-center" title="Quitar juego" @click="quitarDetalle(indice)"><i class="fa-solid fa-trash"></i></DangerButton></div>
                            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-6">
                                <div class="xl:col-span-2"><InputLabel :for="`juego-${indice}`" value="Juego" /><JuegoCatalogoInput v-model="detalle.juego" :input-id="`juego-${indice}`" :error="form.errors[`detalles.${indice}.juego`]" @juego-seleccionado="aplicarConsolas($event, detalle)" /></div>
                                <FormSelect :id="`cuenta-${indice}`" v-model="detalle.tipo_cuenta" label="Tipo de cuenta" :error="form.errors[`detalles.${indice}.tipo_cuenta`]" icon="fa-solid fa-key" required><option value="">Seleccionar</option><option value="Primaria">👑 Cuenta Primaria</option><option value="Secundaria">🎮 Cuenta Secundaria</option></FormSelect>
                                <div>
                                    <FormSelect :id="`consola-${indice}`" v-model="detalle.consola" label="Consola" :error="form.errors[`detalles.${indice}.consola`]" icon="fa-brands fa-playstation" :disabled="detalle.consolas.ps4 !== detalle.consolas.ps5" required><option value="">Seleccionar</option><option v-if="detalle.consolas.ps4" value="PS4">PlayStation 4</option><option v-if="detalle.consolas.ps5" value="PS5">PlayStation 5</option></FormSelect>
                                    <p v-if="detalle.consolas.ps4 !== detalle.consolas.ps5" class="mt-2 text-xs font-bold text-purple-700"><i class="fa-solid fa-lock mr-1"></i>Este juego es exclusivo de {{ detalle.consola }}.</p>
                                </div>
                                <div><InputLabel :for="`cantidad-${indice}`" value="Cantidad" /><TextInput :id="`cantidad-${indice}`" v-model="detalle.cantidad" type="number" min="1" max="20" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors[`detalles.${indice}.cantidad`]" /></div>
                                <div><InputLabel :for="`precio-${indice}`" value="Precio unitario" /><TextInput :id="`precio-${indice}`" :model-value="detalle.precio_unitario" @input="ingresarEntero($event, detalle, 'precio_unitario')" type="text" inputmode="numeric" pattern="[0-9]*" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors[`detalles.${indice}.precio_unitario`]" /></div>
                                <div><InputLabel :for="`descuento-${indice}`" value="Descuento" /><TextInput :id="`descuento-${indice}`" :model-value="detalle.descuento" @input="ingresarEntero($event, detalle, 'descuento')" type="text" inputmode="numeric" pattern="[0-9]*" class="mt-1 block w-full" /></div>
                                <div class="md:col-span-2 xl:col-span-5"><InputLabel :for="`observacion-juego-${indice}`" value="Observaciones" /><TextInput :id="`observacion-juego-${indice}`" v-model="detalle.observaciones" class="mt-1 block w-full" placeholder="Opcional" /></div>
                            </div>
                        </article>
                    </div>
                </SectionCard>

                <SectionCard title="3. Pagos iniciales" description="Son opcionales. Cada método registrado debe incluir su comprobante." icon="fa-solid fa-credit-card text-purple-500">
                    <template #actions><PrimaryButton type="button" class="w-full justify-center sm:w-auto" @click="agregarPago"><i class="fa-solid fa-plus mr-2"></i>Agregar pago</PrimaryButton></template>
                    <div v-if="!form.pagos.length" class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-8 text-center"><i class="fa-solid fa-receipt text-3xl text-gray-400"></i><h3 class="mt-3 font-bold text-gray-900">Sin pagos iniciales</h3><p class="mt-1 text-sm text-gray-500">Puedes crear el pedido ahora y registrar el método después.</p></div>
                    <div class="space-y-4">
                        <article v-for="(pago, indice) in form.pagos" :key="indice" class="rounded-2xl border border-red-100 bg-gradient-to-br from-white via-red-50 to-amber-50 p-4 shadow-md">
                            <div class="mb-4 flex items-center justify-between"><h3 class="font-bold text-gray-900"><i class="fa-solid fa-receipt mr-2 text-red-600"></i>Pago {{ indice + 1 }}</h3><DangerButton type="button" class="h-8 w-8 justify-center" @click="quitarPago(indice)"><i class="fa-solid fa-trash"></i></DangerButton></div>
                            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-6">
                                <FormSelect :id="`metodo-${indice}`" v-model="pago.metodo_pago" label="Método" :error="form.errors[`pagos.${indice}.metodo_pago`]" icon="fa-solid fa-credit-card" required><option value="">Seleccionar</option><option v-for="metodo in metodosPago" :key="metodo" :value="metodo">{{ metodo }}</option></FormSelect>
                                <div><InputLabel :for="`valor-pago-${indice}`" value="Valor bruto" /><TextInput :id="`valor-pago-${indice}`" :model-value="pago.valor_bruto" @input="ingresarEntero($event, pago, 'valor_bruto')" type="text" inputmode="numeric" pattern="[0-9]*" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors[`pagos.${indice}.valor_bruto`]" /></div>
                                <div><InputLabel :for="`fecha-pago-${indice}`" value="Fecha y hora" /><TextInput :id="`fecha-pago-${indice}`" v-model="pago.fecha_pago" type="datetime-local" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors[`pagos.${indice}.fecha_pago`]" /></div>
                                <div><InputLabel :for="`referencia-${indice}`" value="Referencia" /><TextInput :id="`referencia-${indice}`" v-model="pago.referencia" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors[`pagos.${indice}.referencia`]" /></div>
                                <div class="xl:col-span-2"><FileInput :id="`comprobante-${indice}`" label="Comprobante obligatorio" :file-name="pago.comprobante?.name" :error="form.errors[`pagos.${indice}.comprobante`]" required @change="cargarArchivo($event, indice)" /></div>
                                <div class="md:col-span-2 xl:col-span-6"><InputLabel :for="`observacion-pago-${indice}`" value="Observaciones" /><TextInput :id="`observacion-pago-${indice}`" v-model="pago.observaciones" class="mt-1 block w-full" placeholder="Opcional" /></div>
                            </div>
                            <p v-if="pago.metodo_pago === 'Jumpseller'" class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                En pagos Jumpseller hay que registrar el valor neto después de aprobar el pago. Sin ese registro no se podrá generar inventario.
                            </p>
                        </article>
                    </div>
                </SectionCard>

                <div class="grid gap-6 lg:grid-cols-3">
                    <SectionCard class="lg:col-span-2" title="4. Información del pedido" description="Define el canal, moneda y observaciones generales." icon="fa-solid fa-clipboard-list text-amber-500">
                        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                            <FormSelect id="canal-venta" v-model="form.canal_venta" label="Canal de venta" icon="fa-solid fa-store"><option v-for="canal in canales" :key="canal" :value="canal">{{ canal }}</option></FormSelect>
                            <FormSelect id="moneda" v-model="form.moneda" label="Moneda" icon="fa-solid fa-coins"><option value="COP">COP</option><option value="USD">USD</option></FormSelect>
                            <div><InputLabel for="descuento-general" value="Descuento general" /><TextInput id="descuento-general" :model-value="form.descuento" @input="ingresarEntero($event, form, 'descuento')" type="text" inputmode="numeric" pattern="[0-9]*" class="mt-1 block w-full" /></div>
                            <FormTextarea id="observaciones-pedido" v-model="form.observaciones" label="Observaciones" class="md:col-span-3" />
                        </div>
                    </SectionCard>
                    <aside class="rounded-2xl border border-red-100 bg-gradient-to-br from-white via-red-50 to-amber-50 p-5 shadow-md">
                        <h2 class="text-lg font-bold text-gray-900"><i class="fa-solid fa-calculator mr-2 text-red-600"></i>Resumen</h2>
                        <div class="mt-5 space-y-3 text-sm"><div class="flex justify-between"><span class="text-gray-600">Subtotal</span><strong>{{ dinero(subtotalDetalles) }}</strong></div><div class="flex justify-between"><span class="text-gray-600">Descuento</span><strong class="text-red-600">-{{ dinero(form.descuento) }}</strong></div><div class="flex justify-between border-t border-red-100 pt-4 text-xl"><span class="font-bold">Total</span><strong class="text-green-700">{{ dinero(total) }}</strong></div><div class="flex justify-between rounded-lg bg-white p-3"><span class="text-gray-600">Pagos registrados</span><strong>{{ dinero(pagosRegistrados) }}</strong></div></div>
                        <PrimaryButton class="mt-5 w-full justify-center py-3" :disabled="form.processing"><i class="fa-solid fa-floppy-disk mr-2"></i>{{ form.processing ? 'Guardando...' : 'Crear pedido' }}</PrimaryButton>
                    </aside>
                </div>
            </form>
            <ClienteFormModal :show="editandoCliente" :cliente="clienteSeleccionado" @close="editandoCliente = false" @updated="clienteActualizado" />
        </template>
    </LayoutPageHeader>
</template>
