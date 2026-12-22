<script setup>
import { defineProps } from "vue";
import { Link, Head, router, useForm, usePage } from "@inertiajs/vue3";
import Modal from '@/Components/Modal.vue';
import LayoutPageHeader from '@/Layouts/LayoutPageHeader.vue';
import Swal from 'sweetalert2';
import { computed, nextTick, ref, watch } from 'vue';
import TextInput from '@/Components/TextInput.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Checkbox from '@/Components/Checkbox.vue';
import JuegoCatalogoInput from '@/Components/JuegoCatalogoInput.vue';
import axios from 'axios';
import { copiarTexto } from '@/Utils/portapapeles';
import { claseBadgeMonedaMadre, monedaMadreDe } from '@/Utils/monedaMadre';

const confirmingCorreoEditar = ref(false);
const correoInput = ref(null);
const searchQuery = ref('');  // Añadimos la referencia para la búsqueda

const props = defineProps({
    correos: Object,
    search: String,
    mensaje_correo_creado: String,
    icon_mensaje: String,
});

const form = useForm({
    id: 0,
    correo: '', 
    contrasena: '', 
    disponible: '',
    fecha_nacimiento: '',
    juego: '',
    precio_usd: '',
    codigo: '',
    primaria_ps4: '',
    primaria_ps5: '',
    secundaria: '',
});

watch(
    () => [form.primaria_ps4, form.primaria_ps5, form.secundaria],
    ([ps4, ps5, secundaria]) => {
        form.disponible = !(Number(ps4) === 2 && Number(ps5) === 2 && Number(secundaria) === 1);
    },
);

searchQuery.value = props.search ?? '';

const swalWithTailwind = Swal.mixin({
    buttonsStyling: true
});

if (props.mensaje_correo_creado != '') {
    swalWithTailwind.fire({
        title: props.mensaje_correo_creado,
        icon: props.icon_mensaje,
    });
}

const saldoMadreDisponible = ref(0);
const monedaMadreDisponible = ref('USD');
const correoMadreNombre = ref('');
const codigosGuardados = ref(0);
const consolasJuego = ref({ ps4: true, ps5: true });
const generandoCodigoMadre = ref(null);
const page = usePage();
const puedeGenerarCodigos = computed(() => page.props.auth?.permissions?.includes('codigos.generar'));

const aplicarConsolas = (juego) => {
    const consola = String(juego?.consola || '').toUpperCase();
    const ps4 = consola.includes('PS4');
    const ps5 = consola.includes('PS5');
    consolasJuego.value = ps4 || ps5 ? { ps4, ps5 } : { ps4: true, ps5: true };
    if (ps5 && !ps4) form.primaria_ps4 = 2;
    if (ps4 && !ps5) form.primaria_ps5 = 2;
};

const editarModal = (correo) => {
    consolasJuego.value = { ps4: true, ps5: true };
    form.id = correo.id;
    form.contrasena = correo.contrasena;
    form.disponible = correo.disponible == 1;
    form.fecha_nacimiento = new Date(correo.fecha_nacimiento).toISOString().split('T')[0];
    form.juego = correo.juego;
    form.precio_usd = correo.precio_usd;
    form.precio_cop = correo.precio_cop;
    form.primaria_ps5 = correo.primaria_ps5;
    form.primaria_ps4 = correo.primaria_ps4;
    form.secundaria = correo.secundaria;
    saldoMadreDisponible.value = Number(correo.correo_madre?.saldo_usd ?? 0) + Number(correo.precio_usd ?? 0);
    monedaMadreDisponible.value = monedaMadreDe(correo.correo_madre?.moneda_saldo);
    correoMadreNombre.value = correo.correo_madre?.correo ?? `Madre #${correo.id_correo_madre}`;
    codigosGuardados.value = Number(
        correo.es_cuenta_madre
            ? Number(correo.correo_madre?.codigos_disponibles_count || 0) + Number(correo.codigos_disponibles_count || 0)
            : correo.codigos_disponibles_count
    ) || 0;
    confirmingCorreoEditar.value = true;
    nextTick(() => correoInput.value?.focus());
};

const saldoInsuficiente = computed(() => {
    if (form.precio_usd === '' || form.precio_usd === null) {
        return false;
    }

    return Number(form.precio_usd) > saldoMadreDisponible.value;
});

// Función para realizar la búsqueda
const buscarCorreo = () => {
    router.get(route('correo-juegos.index'), {
        search: searchQuery.value.trim(),
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const editarCorreo = () => {
    if (saldoInsuficiente.value) {
        return;
    }

    const params = new URLSearchParams(window.location.search);

    form
        .transform((data) => ({
            ...data,
            page: params.get('page') || 1,
            search: params.get('search') || '',
        }))
        .put(route("correo-juegos.update", form.id), {
            preserveScroll: true,
            onSuccess: () => {
                swalWithTailwind.fire({
                    title: props.mensaje_correo_creado,
                    icon: props.icon_mensaje,
                });
                closeModal();
            },
        });
};

const closeModal = () => {
    confirmingCorreoEditar.value = false;
    codigosGuardados.value = 0;
    form.reset();
};

// Confirmación antes de eliminar un correo
const cambiarSuspension = (correo) => {
    const suspender = !correo.suspendido;
    swalWithTailwind.fire({
        title: suspender ? '¿Suspender esta cuenta?' : '¿Reactivar esta cuenta?',
        text: suspender
            ? 'Quedará no disponible y no se volverá a vender hasta que la reactives.'
            : 'Volverá a estar disponible si todavía tiene cupos.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: suspender ? 'Sí, suspender' : 'Sí, reactivar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: suspender ? '#d97706' : '#15803d',
        reverseButtons: true,
    }).then((result) => {
        if (!result.isConfirmed) return;
        router.patch(route('correo-juegos.suspension', correo.id), { suspendido: suspender }, {
            preserveScroll: true,
            onSuccess: () => {
                swalWithTailwind.fire({
                    title: suspender ? 'Cuenta suspendida' : 'Cuenta reactivada',
                    icon: 'success',
                    timer: 1400,
                    showConfirmButton: false,
                });
            },
            onError: () => {
                swalWithTailwind.fire({
                    title: 'No se pudo actualizar la suspensión',
                    icon: 'error',
                });
            },
        });
    });
};

const eliminarCorreo = (id) => {
    swalWithTailwind.fire({
        title: '¿Seguro que deseas eliminar este correo juego?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: '<i class="fa-solid fa-check"></i> Si, eliminar',
        cancelButtonText: '<i class="fa-solid fa-ban"></i> Cancelar',
    }).then((result) => {
        if (result.isConfirmed) {
            form.delete(route("correo-juegos.destroy", id), {
                onSuccess: () => {
                    // Acción después de la eliminación exitosa
                    swalWithTailwind.fire({
                        title: 'Correo eliminado correctamente',
                        icon: 'success',
                    });
                },
                onError: () => {
                    // Acción si hay un error
                    swalWithTailwind.fire({
                        title: 'Hubo un error al eliminar el correo',
                        icon: 'error',
                    });
                },
            });
        }
    });
};

const generarCodigoJuego = async (correo) => {
    if (!correo.correo) {
        await Swal.fire({
            title: 'No se encontró el correo del juego',
            text: 'No fue posible identificar la cuenta para generar el código.',
            icon: 'error',
        });
        return;
    }

    const confirmacion = await Swal.fire({
        title: `¿Generar código de ${correo.juego || 'este juego'}?`,
        text: `${correo.correo}. El código quedará marcado como utilizado.`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí, generar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#7e22ce',
        reverseButtons: true,
    });
    if (!confirmacion.isConfirmed) return;

    generandoCodigoMadre.value = correo.id;
    try {
        const { data } = await axios.get(route('codigo-generar-disponible'), {
            params: { correo: correo.correo },
        });

        if (!data || Object.keys(data).length === 0) {
            await Swal.fire({
                title: 'No hay códigos registrados',
                text: `${correo.juego || 'Este juego'} no tiene códigos de verificación cargados para ${correo.correo}.`,
                icon: 'warning',
                confirmButtonColor: '#7e22ce',
            });
            return;
        }

        if (data.mensaje) {
            await Swal.fire({
                title: 'No hay códigos disponibles',
                text: data.mensaje,
                icon: 'warning',
                confirmButtonColor: '#7e22ce',
            });
            return;
        }

        const resultado = await Swal.fire({
            title: 'Código de verificación',
            text: `${data.codigo}${data.ultimo_codigo ? '\nEste era el último código disponible.' : ''}`,
            icon: data.ultimo_codigo ? 'warning' : 'success',
            showCancelButton: true,
            confirmButtonText: '<i class="fa-solid fa-copy mr-2"></i>Copiar código',
            cancelButtonText: 'Cerrar',
            confirmButtonColor: '#7e22ce',
        });

        if (resultado.isConfirmed) {
            await copiarTexto(data.codigo);
            await Swal.fire({
                title: 'Código copiado',
                icon: 'success',
                timer: 1300,
                showConfirmButton: false,
            });
        }
    } catch (error) {
        await Swal.fire({
            title: 'No se pudo generar el código',
            text: error.response?.status === 403
                ? 'No tienes permiso para generar códigos de verificación.'
                : 'Ocurrió un error al consultar los códigos. Intenta nuevamente.',
            icon: 'error',
        });
    } finally {
        generandoCodigoMadre.value = null;
    }
};

const formatearFecha = (fecha) => {
  if (!fecha) return "";
  return new Intl.DateTimeFormat("es-CO", { day: "2-digit", month: "2-digit", year: "numeric" }).format(new Date(fecha));
};
</script>

<template>

    <Head title="Correos Juegos" />
    <LayoutPageHeader>
        <template #titulo-pagina>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">🎮 Correos Juegos</h2>
        </template>

        <template #contenido-pagina>
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <section>
                    <!-- Filtro de búsqueda -->
                    <div class="flex justify-between items-center mb-4">
                        <form class="flex space-x-4 w-3/6" @submit.prevent="buscarCorreo">
                            <TextInput v-model="searchQuery" type="text" placeholder="Buscar correo..." class="block w-full" />
                            <PrimaryButton type="submit">
                                <i class="fa-solid fa-magnifying-glass"></i>
                            </PrimaryButton>
                        </form>
                        <Link :href="route('correo-juegos.create')">
                            <PrimaryButton>
                                + Nuevo Correo Juego
                            </PrimaryButton>
                        </Link>
                    </div>

                    <div class="overflow-x-auto shadow rounded-lg">
                        <table class="min-w-full border border-gray-200">
                            <thead>
                                <tr class="bg-gray-100 border-b">
                                    <th class="sticky right-0 bg-gray-100 px-4 py-2 z-10">
                                        Acciones
                                    </th>
                                    <th class="px-4 py-2 text-left">Cuenta</th>
                                    <th class="px-4 py-2 text-left">Juego</th>
                                    <th class="px-4 py-2 text-left">Licencias</th>
                                    <th class="px-4 py-2 text-left">Precios</th>
                                    <th class="px-4 py-2 text-left">Nacimiento</th>
                                    <th class="px-4 py-2 text-left">Disponible</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="correo in props.correos.data" :key="correo.id"
                                    class="border-b hover:bg-gray-100">
                                    <td class="sticky right-0 bg-white px-4 py-2 z-10">
                                        <div class="flex flex-col items-center gap-2">
                                            <SecondaryButton class="w-8 h-8 flex items-center justify-center"
                                                @click="editarModal(correo)"
                                            >
                                                <i class="fa-solid fa-user-pen"></i>
                                            </SecondaryButton>

                                            <SecondaryButton
                                                class="w-8 h-8 flex items-center justify-center"
                                                :class="correo.suspendido ? 'text-green-700' : 'text-amber-700'"
                                                :title="correo.suspendido ? 'Reactivar cuenta' : 'Suspender cuenta'"
                                                @click="cambiarSuspension(correo)"
                                            >
                                                <i :class="correo.suspendido ? 'fa-solid fa-play' : 'fa-solid fa-pause'"></i>
                                            </SecondaryButton>

                                            <DangerButton class="w-8 h-8 flex items-center justify-center"
                                                @click="eliminarCorreo(correo.id)">
                                                <i class="fa-solid fa-trash"></i>
                                            </DangerButton>
                                        </div>
                                    </td>

                                    <td class="px-4 py-2">
                                        <div class="bg-gray-50 rounded-lg p-2 min-w-[220px]">
                                            <div class="flex items-center gap-2 text-md">
                                                <i class="fa-solid fa-envelope text-blue-500"></i>
                                                <span class="truncate">{{ correo.correo }}</span>
                                                <span
                                                    v-if="correo.es_cuenta_madre"
                                                    class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-900"
                                                >
                                                    <i class="fa-solid fa-crown"></i>
                                                    Madre
                                                </span>
                                                <span
                                                    v-if="correo.suspendido"
                                                    class="inline-flex items-center gap-1 rounded-full bg-orange-100 px-2 py-0.5 text-[11px] font-bold text-orange-800"
                                                >
                                                    <i class="fa-solid fa-ban"></i>
                                                    Suspendido
                                                </span>
                                            </div>

                                            <div class="flex items-center gap-2 text-md text-gray-600 mt-1">
                                                <i class="fa-solid fa-key text-amber-500"></i>
                                                <span>{{ correo.contrasena }}</span>
                                            </div>

                                            <div v-if="correo.id_correo_madre" class="mt-1.5 flex items-start gap-2 text-sm text-purple-700">
                                                <i class="fa-solid fa-link mt-1 text-purple-500"></i>
                                                <div class="flex flex-col items-start gap-1">
                                                    <Link
                                                        :href="route('correo-madre.show', correo.id_correo_madre)"
                                                        class="font-bold underline decoration-purple-300 underline-offset-2 hover:text-purple-900"
                                                        :title="`Ver Madre #${correo.id_correo_madre} y sus hijos`"
                                                    >
                                                        Madre #{{ correo.id_correo_madre }}
                                                    </Link>
                                                    <button
                                                        v-if="puedeGenerarCodigos"
                                                        type="button"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-purple-200 bg-purple-50 text-purple-700 transition hover:bg-purple-100 disabled:cursor-wait disabled:opacity-60"
                                                        :disabled="generandoCodigoMadre === correo.id"
                                                        :title="`Generar código de verificación de ${correo.juego || correo.correo}`"
                                                        :aria-label="`Generar código de verificación de ${correo.juego || correo.correo}`"
                                                        @click="generarCodigoJuego(correo)"
                                                    >
                                                        <i :class="generandoCodigoMadre === correo.id ? 'fa-spinner fa-spin' : 'fa-key'" class="fa-solid"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-2">
                                        <div class="bg-gray-50 rounded-lg p-2 min-w-[220px]">
                                            <div class="flex items-center gap-2 text-md">
                                                <i class="fa-solid fa-gamepad text-purple-500"></i>

                                                <span class="font-semibold text-gray-900">
                                                    {{ correo.juego }}
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-2">
                                        <div class="flex flex-wrap gap-1">
                                            <span class="inline-flex items-center bg-gradient-to-r from-blue-100 to-blue-200 text-blue-900 px-3 py-1 rounded-lg text-xs font-bold shadow-sm">
                                                PS4: {{ correo.primaria_ps4 }}
                                            </span>

                                            <span class="inline-flex items-center bg-gradient-to-r from-indigo-100 to-indigo-200 text-indigo-900 px-3 py-1 rounded-lg text-xs font-bold shadow-sm">
                                                PS5: {{ correo.primaria_ps5 }}
                                            </span>

                                            <span class="inline-flex items-center bg-gradient-to-r from-green-100 to-green-200 text-green-900 px-3 py-1 rounded-lg text-xs font-bold shadow-sm">
                                                SEC: {{ correo.secundaria }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-2">
                                        <div class="inline-flex flex-col gap-1">
                                            <div class="rounded-lg px-3 py-1 text-xs font-bold shadow-sm" :class="claseBadgeMonedaMadre(correo.correo_madre?.moneda_saldo)">
                                                {{ monedaMadreDe(correo.correo_madre?.moneda_saldo) }} {{ correo.precio_usd }}
                                            </div>

                                            <div class="bg-gradient-to-r from-green-100 to-green-200 text-green-900 px-3 py-1 rounded-lg text-xs font-bold shadow-sm">
                                                COP ${{ Number(correo.precio_cop).toLocaleString('es-CO') }}
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-2">{{ formatearFecha(correo.fecha_nacimiento) }}</td>
                                    <td class="px-4 py-2">
                                        <span
                                            :class="[
                                                'inline-flex items-center gap-1 px-2 py-1 rounded-full text-xs font-semibold',
                                                correo.suspendido
                                                    ? 'bg-orange-100 text-orange-800'
                                                    : (correo.disponible == 1
                                                        ? 'bg-green-100 text-green-800'
                                                        : 'bg-red-100 text-red-800')
                                            ]"
                                        >
                                            <i
                                                :class="correo.suspendido
                                                    ? 'fa-solid fa-ban'
                                                    : (correo.disponible == 1
                                                        ? 'fa-solid fa-circle-check'
                                                        : 'fa-solid fa-circle-xmark')"
                                            ></i>

                                            {{ correo.suspendido ? 'Suspendido' : (correo.disponible == 1 ? 'Disponible' : 'No disponible') }}
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="props.correos.data.length === 0">
                                    <td class="px-4 py-2 text-center" colspan="12">
                                        No hay correos registrados.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Paginación -->
                    <div class="mt-4">
                        <div class="flex flex-wrap justify-center gap-2">
                            <template v-for="(link, index) in props.correos.links" :key="index">
                                <Link
                                    v-if="link.url"
                                    :href="link.url"
                                    v-html="link.label"
                                    class="px-3 py-2 border rounded-md text-xs font-semibold transition ease-in-out duration-150"
                                    :class="link.active
                                        ? 'bg-gray-800 text-white border-gray-800'
                                        : 'bg-gray-200 text-gray-700 border-transparent hover:bg-gray-300'"
                                />
                            </template>
                        </div>
                    </div>

                </section>
            </div>

            <Modal :show="confirmingCorreoEditar" @close="closeModal">
                <div class="p-6">
                    <h2 class="text-lg font-medium text-gray-900">
                        Editar correo juego
                    </h2>

                    <div class="mt-6">
                        <InputLabel for="contrasena" value="Contraseña" />

                        <TextInput id="contrasena" v-model="form.contrasena" type="text" class="mt-1 block w-full"
                            autocomplete="contrasena" />

                        <InputError :message="form.errors.contrasena" class="mt-2" />
                    </div>

                    <div class="mt-6">
                        <InputLabel for="fecha_nacimiento" value="Fecha Nacimiento" />

                        <TextInput id="fecha_nacimiento" ref="fecha_nacimiento" v-model="form.fecha_nacimiento" type="date"
                            class="mt-1 block w-full" autocomplete="fecha_nacimiento"  min="1900-01-01" max="2100-12-31"/>

                        <InputError :message="form.errors.fecha_nacimiento" class="mt-2" />
                    </div>

                    <div class="mt-6">
                        <InputLabel for="juego_editar" value="Juego" />
                        <JuegoCatalogoInput
                            v-if="confirmingCorreoEditar"
                            :key="form.id"
                            v-model="form.juego"
                            input-id="juego_editar"
                            :error="form.errors.juego"
                            @juego-seleccionado="aplicarConsolas"
                        />
                    </div>

                    <div class="mt-6">
                        <InputLabel for="precio_usd" :value="`Precio ${monedaMadreDisponible}`" />

                        <TextInput id="precio_usd" ref="precio_usd" v-model="form.precio_usd" type="number" 
                            step="0.01"
                            inputmode="decimal"
                            class="mt-1 block w-full" 
                            autocomplete="precio_usd"/>

                        <p v-if="correoMadreNombre" class="mt-2 text-sm text-gray-600">
                            Madre: {{ correoMadreNombre }} · Disponible:
                            <span class="font-semibold">{{ saldoMadreDisponible }} {{ monedaMadreDisponible }}</span>
                            (saldo actual + precio de este juego)
                        </p>
                        <p v-if="saldoInsuficiente" class="mt-2 text-sm font-semibold text-red-600">
                            La madre no tiene saldo suficiente. Máximo: {{ saldoMadreDisponible }} {{ monedaMadreDisponible }}.
                        </p>
                        <InputError :message="form.errors.precio_usd" class="mt-2" />
                    </div>

                    <div class="mt-6">
                        <InputLabel for="codigo" value="Códigos de verificación" />

                        <div class="mt-2 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
                            <p class="font-bold">
                                <i class="fa-solid fa-shield-halved mr-2"></i>
                                {{ codigosGuardados }} códigos disponibles guardados
                            </p>
                            <p class="mt-1 text-xs text-blue-700">
                                El campo permanece vacío. Pega códigos únicamente cuando quieras reemplazar el banco actual.
                            </p>
                        </div>

                        <div class="relative">
                            <textarea
                                id="codigo"
                                ref="codigo"
                                rows="4"
                                v-model="form.codigo"
                                placeholder="Pega los nuevos códigos, uno por línea..."
                                class="
                                    mt-1
                                    block
                                    w-full

                                    rounded-xl

                                    border
                                    border-red-500/30

                                    bg-gradient-to-r
                                    from-white
                                    via-red-50
                                    to-amber-50

                                    px-4
                                    py-3
                                    pr-10

                                    text-gray-800
                                    font-medium

                                    placeholder:text-gray-400

                                    shadow-md

                                    transition-all
                                    duration-300

                                    hover:border-red-500/50

                                    focus:outline-none
                                    focus:border-amber-500

                                    focus:ring-4
                                    focus:ring-red-500/20

                                    focus:shadow-lg
                                    focus:shadow-red-500/20

                                    resize-y
                                "
                            ></textarea>

                            <div
                                class="
                                    pointer-events-none
                                    absolute
                                    top-4
                                    right-3

                                    text-amber-500
                                "
                            >
                                <i class="fa-solid fa-key"></i>
                            </div>
                        </div>

                        <InputError :message="form.errors.codigo" class="mt-2" />
                    </div>

                    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div v-if="consolasJuego.ps4" class="flex flex-col">
                            <InputLabel for="primaria_ps4" value="Primaria PS4" />
                            <TextInput
                                id="primaria_ps4"
                                ref="primaria_ps4"
                                v-model="form.primaria_ps4"
                                type="number"
                                min="0"
                                max="2"
                                class="mt-1 block w-full"
                                autocomplete="primaria_ps4"
                            />
                            <InputError :message="form.errors.primaria_ps4" class="mt-2" />
                        </div>

                        <div v-if="consolasJuego.ps5" class="flex flex-col">
                            <InputLabel for="primaria_ps5" value="Primaria PS5" />
                            <TextInput
                                id="primaria_ps5"
                                ref="primaria_ps5"
                                v-model="form.primaria_ps5"
                                type="number"
                                min="0"
                                max="2"
                                class="mt-1 block w-full"
                                autocomplete="primaria_ps5"
                            />
                            <InputError :message="form.errors.primaria_ps5" class="mt-2" />
                        </div>

                        <div class="flex flex-col">
                            <InputLabel for="secundaria" value="Secundaria" />
                            <TextInput
                                id="secundaria"
                                ref="secundaria"
                                v-model="form.secundaria"
                                type="number"
                                min="0"
                                max="1"
                                class="mt-1 block w-full"
                                autocomplete="secundaria"
                            />
                            <InputError :message="form.errors.secundaria" class="mt-2" />
                        </div>
                    </div>

                    <div class="block mt-6">
                        <label class="flex items-center">
                            <Checkbox name="disponible" v-model:checked="form.disponible" disabled />
                            <span class="ms-2 text-sm text-gray-600">Correo disponible</span>
                        </label>
                    </div>

                    <div class="mt-6 flex justify-end">
                        <SecondaryButton @click="closeModal"> {{ $t("Cancel") }}
                        </SecondaryButton>

                        <PrimaryButton class="ms-3" :class="{ 'opacity-25': form.processing || saldoInsuficiente }"
                            :disabled="form.processing || saldoInsuficiente" @click="editarCorreo">
                            Editar
                        </PrimaryButton>
                    </div>
                </div>
            </Modal>
        </template>
    </LayoutPageHeader>
</template>
