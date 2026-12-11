<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { defineProps } from "vue";
import TextInput from '@/Components/TextInput.vue';
import { useForm, Head } from '@inertiajs/vue3';
import LayoutPageHeader from '@/Layouts/LayoutPageHeader.vue';
import { ref, watch } from "vue";
import axios from "axios";
import Swal from 'sweetalert2';
import { copiarTexto } from '@/Utils/portapapeles';

const props = defineProps({
    modelValue: String,
    correo: String
});

const form = useForm({
    correo: props.correo,
    codigo: "",
});

const swalWithTailwind = Swal.mixin({
    buttonsStyling: true
});

// Emitir cambios al padre
const emit = defineEmits(["update:modelValue"]);

// Variables reactivas
form.correo = ref(props.correo || "");
const sugerencias = ref([]);
const contrasena = ref();
const codigoVF = ref();
const habilitarContrasena = ref(false);
const correoSeleccionado = ref('');
const copiado = ref(null);
const claseBotonCopiar = 'flex h-[42px] w-[42px] shrink-0 items-center justify-center rounded-xl bg-gradient-to-r from-red-500 to-amber-500 text-white shadow-md transition hover:from-red-600 hover:to-amber-500 disabled:cursor-not-allowed disabled:opacity-40';

const copiarCampo = async (texto, clave) => {
    const valor = String(texto ?? '').trim();
    if (!valor) {
        return;
    }

    try {
        await copiarTexto(valor);
        copiado.value = clave;
        setTimeout(() => {
            if (copiado.value === clave) {
                copiado.value = null;
            }
        }, 1400);
    } catch (error) {
        console.error('No se pudo copiar:', error);
    }
};

// Observa cambios en modelValue y actualiza searchQuery
watch(
    () => props.modelValue,
    (nuevoValor) => {
        form.correo = nuevoValor;
    }
);

const textoCorreo = () => String(form.correo ?? '').trim();

const esMismoCorreo = (correo) =>
    String(correo ?? '').trim().toLowerCase() === textoCorreo().toLowerCase();

// Función para buscar correos en el backend
const buscarCorreos = async () => {
    form.errors.correo = '';
    const escrito = textoCorreo();

    if (escrito.length < 1) {
        sugerencias.value = [];
        habilitarContrasena.value = false;
        correoSeleccionado.value = '';
        return;
    }

    if (correoSeleccionado.value && !esMismoCorreo(correoSeleccionado.value)) {
        habilitarContrasena.value = false;
        correoSeleccionado.value = '';
        contrasena.value = '';
        codigoVF.value = '';
    }

    try {
        const { data } = await axios.get(route("buscar-correos"), {
            params: { q: escrito },
        });
        sugerencias.value = data;

        const coincidenciaExacta = (data || []).find((correo) => esMismoCorreo(correo.correo));
        if (coincidenciaExacta) {
            if (esMismoCorreo(correoSeleccionado.value)) {
                sugerencias.value = [];
                return;
            }

            await seleccionarCorreo(coincidenciaExacta);
            return;
        }

        if (!data.length) {
            form.errors.correo = 'No se encontró ningún correo';
        }
    } catch (error) {
        console.error("Error buscando correos:", error);
    }
};

// Función para seleccionar un correo
const seleccionarCorreo = async (correo) => {
    form.correo = correo.correo;
    contrasena.value = correo.contrasena;
    sugerencias.value = [];
    correoSeleccionado.value = correo.correo;
    emit("update:modelValue", correo.correo);

    try {
        const { data } = await axios.get(route("consultar-codigo"), {
            params: { correo: correo.correo },
        });

        codigoVF.value = data;
        habilitarContrasena.value = true;
    } catch (error) {
        console.error("Error buscando codigo:", error);
    }
};

if (form.correo && form.correo !== null && form.correo !== "") {
    (async () => {
        try {
            const { data } = await axios.get(route("buscar-correos"), {
                params: { q: form.correo },
            });
            sugerencias.value = data;
            if (sugerencias.value.length > 0) {
                // Buscar el objeto que coincida con el correo
                const encontrado = sugerencias.value.find(c => c.correo === form.correo);
                if (encontrado) {
                    seleccionarCorreo(encontrado);
                }
            } else {
                form.errors.correo = 'No se encontró ningún correo';
            }
        } catch (error) {
            console.error("Error buscando correos:", error);
        }
    })();
}

// Función para manejar el envío manualmente
const submitForm = () => {
    form.post(route("codigo-verificacion.store"), {
        onSuccess: () => {
            swalWithTailwind.fire({
                title: 'Codigos creados correctamente',
                icon: "success",
            });
            form.reset();
            habilitarContrasena.value = false;
            correoSeleccionado.value = '';
            codigoVF.value = "";
            contrasena.value = "";
        },
        onError: (errors) => {
            console.log("Errores en el formulario:", errors);
        },
    });
};

</script>

<template>
    <Head title="Crear Codigo Verificacion" />
    <LayoutPageHeader>
        <template #titulo-pagina>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">🔨 Crear Codigos Verificación</h2>
        </template>

        <template #contenido-pagina>       
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <section>
                    <header>
                        <h2 class="text-lg font-medium text-gray-900">Información codigos verificación</h2>

                        <p class="mt-1 text-sm text-gray-600">
                            Datos para la creación de codigos para los correos
                        </p>
                    </header>
                    <form @submit.prevent="submitForm" class="mt-6 space-y-6 w-full md:w-1/2">
                        <div>
                            <InputLabel for="correo" :value="$t('Email')" />

                            <div class="mt-1 flex items-start gap-2">
                                <div class="relative w-full min-w-0">
                                    <TextInput
                                        id="correo"
                                        ref="correo"
                                        v-model="form.correo"
                                        @input="buscarCorreos"
                                        type="text"
                                        class="w-full"
                                        autocomplete="off"
                                        required
                                    />

                                    <ul
                                        v-if="form.correo !== '' && sugerencias.length !== 0"
                                        class="absolute z-20 bg-white border border-gray-300 w-full mt-1 rounded-md shadow-md"
                                    >
                                        <li
                                            v-for="correo in sugerencias"
                                            :key="correo.id"
                                            @click="seleccionarCorreo(correo)"
                                            class="p-2 cursor-pointer bg-white hover:bg-gray-100 text-black"
                                        >
                                            {{ correo.correo }}
                                        </li>
                                    </ul>
                                </div>
                                <button
                                    v-if="habilitarContrasena"
                                    type="button"
                                    :class="claseBotonCopiar"
                                    :title="copiado === 'correo' ? 'Copiado' : 'Copiar correo'"
                                    @click="copiarCampo(form.correo, 'correo')"
                                >
                                    <i :class="copiado === 'correo' ? 'fa-solid fa-check' : 'fa-regular fa-copy'"></i>
                                </button>
                            </div>
                        
                            <InputError class="mt-2" :message="form.errors.correo" />
                        </div>

                        <div v-if="habilitarContrasena" class="flex items-start gap-4 w-full">
                            <div class="min-w-0 flex-1">
                                <InputLabel :value="$t('Password')" />
                                <div class="mt-1 flex items-center gap-2">
                                    <TextInput
                                        v-model="contrasena"
                                        type="text"
                                        class="w-full"
                                        disabled="true"
                                    />
                                    <button
                                        type="button"
                                        :class="claseBotonCopiar"
                                        :disabled="!String(contrasena || '').trim()"
                                        :title="copiado === 'contrasena' ? 'Copiado' : 'Copiar contraseña'"
                                        @click="copiarCampo(contrasena, 'contrasena')"
                                    >
                                        <i :class="copiado === 'contrasena' ? 'fa-solid fa-check' : 'fa-regular fa-copy'"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="w-1/3 min-w-[8rem]">
                                <InputLabel value="Codigo" />
                                <div class="mt-1 flex items-center gap-2">
                                    <TextInput
                                        v-model="codigoVF"
                                        type="text"
                                        class="w-full"
                                        disabled="true"
                                    />
                                    <button
                                        type="button"
                                        :class="claseBotonCopiar"
                                        :disabled="!String(codigoVF || '').trim()"
                                        :title="copiado === 'codigo-actual' ? 'Copiado' : 'Copiar código'"
                                        @click="copiarCampo(codigoVF, 'codigo-actual')"
                                    >
                                        <i :class="copiado === 'codigo-actual' ? 'fa-solid fa-check' : 'fa-regular fa-copy'"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div>
                            <InputLabel for="codigo" value="Codigos" />

                            <textarea
                                id="codigo"
                                ref="codigo"
                                rows="4"
                                v-model="form.codigo"
                                required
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

                                    text-gray-800
                                    font-medium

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


                            <InputError :message="form.errors.codigo" class="mt-2" />
                        </div>

                        <div class="flex items-center gap-4">
                            <PrimaryButton :disabled="form.processing">{{ $t("Save") }}</PrimaryButton>
                        </div>
                    </form>
                </section>
            </div>
        </template>
    </LayoutPageHeader>
</template>