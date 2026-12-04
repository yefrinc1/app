<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ token: String, cliente: Object, expiresAt: String });
const telefonoBloqueado = Boolean(props.cliente?.telefono_bloqueado);
const usuarioBloqueado = Boolean(props.cliente?.usuario_bloqueado);
const form = useForm({
    name: props.cliente?.nombre ?? '',
    codigo_pais: props.cliente?.codigo_pais ?? '57',
    telefono: props.cliente?.telefono ?? '',
    usuario: props.cliente?.usuario ?? '',
    email: props.cliente?.email ?? '',
    password: '',
    password_confirmation: '',
});
const enviar = () => form.post(route('portal.activar.store', props.token), {
    onFinish: () => form.reset('password', 'password_confirmation'),
});
</script>

<template>
    <GuestLayout>
        <Head title="Activar portal de clientes" />
        <div class="mb-6 text-center"><h1 class="text-2xl font-black text-gray-900">Activa tu portal MRJUEGOZ</h1><p class="mt-2 text-sm text-gray-600">Crea tus datos de acceso para consultar tus juegos y tutoriales.</p></div>
        <div class="mb-5 rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm text-blue-900"><p class="font-bold"><i class="fa-solid fa-shield-halved mr-2"></i>Compra identificada</p><p class="mt-1">{{ cliente.contacto }}</p><p class="mt-2 text-xs text-blue-700">Verifica tus datos. Los campos que no estén registrados deben completarse para activar la cuenta.</p></div>
        <form class="space-y-4" @submit.prevent="enviar">
            <div><InputLabel for="portal-name" value="Nombre" /><TextInput id="portal-name" v-model="form.name" required autofocus autocomplete="name" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors.name" /></div>
            <div>
                <InputLabel value="Teléfono" />
                <p v-if="telefonoBloqueado" class="mt-1 text-xs font-semibold text-emerald-700"><i class="fa-solid fa-lock mr-1"></i>Este dato ya está registrado y no se puede modificar.</p>
                <div class="mt-1 grid grid-cols-[80px_minmax(0,1fr)] gap-2">
                    <div><div class="flex h-[42px] items-center rounded-xl border border-red-500/40 bg-gradient-to-r from-white via-red-50 to-amber-50 shadow-md transition-all duration-300 focus-within:border-amber-500 focus-within:ring-4 focus-within:ring-red-500/20 focus-within:shadow-lg focus-within:shadow-red-500/20" :class="{ 'cursor-not-allowed bg-gray-100 opacity-70': telefonoBloqueado }"><span class="pl-3 text-sm font-semibold text-red-500">+</span><input id="portal-country-code" v-model="form.codigo_pais" required :readonly="telefonoBloqueado" inputmode="numeric" autocomplete="tel-country-code" maxlength="5" class="min-w-0 w-full border-0 bg-transparent px-1 py-2 text-sm text-gray-900 outline-none ring-0 focus:border-0 focus:outline-none focus:ring-0" :class="{ 'cursor-not-allowed': telefonoBloqueado }" aria-label="Código de país" /></div><InputError class="mt-2" :message="form.errors.codigo_pais" /></div>
                    <div><TextInput id="portal-phone" v-model="form.telefono" required :readonly="telefonoBloqueado" type="tel" inputmode="numeric" autocomplete="tel-national" placeholder="3001234567" class="block w-full" :class="{ 'cursor-not-allowed opacity-70': telefonoBloqueado }" /><InputError class="mt-2" :message="form.errors.telefono" /></div>
                </div>
            </div>
            <div>
                <InputLabel for="portal-user" value="Usuario de Instagram" />
                <p v-if="usuarioBloqueado" class="mt-1 text-xs font-semibold text-emerald-700"><i class="fa-solid fa-lock mr-1"></i>Este dato ya está registrado y no se puede modificar.</p>
                <div class="mt-1 flex overflow-hidden rounded-xl border border-red-500/40 bg-gradient-to-r from-white via-red-50 to-amber-50 shadow-md transition-all duration-300 focus-within:border-amber-500 focus-within:ring-4 focus-within:ring-red-500/20 focus-within:shadow-lg focus-within:shadow-red-500/20" :class="{ 'cursor-not-allowed opacity-70': usuarioBloqueado }">
                    <span class="inline-flex items-center border-r border-red-200 bg-red-50/80 px-3 text-sm font-black text-red-600">@</span>
                    <input id="portal-user" v-model="form.usuario" required :readonly="usuarioBloqueado" type="text" autocomplete="off" placeholder="usuario" class="min-w-0 w-full border-0 bg-transparent px-4 py-2.5 text-sm text-gray-900 outline-none ring-0 placeholder:text-gray-400 focus:border-0 focus:outline-none focus:ring-0" :class="{ 'cursor-not-allowed bg-gray-100/70': usuarioBloqueado }" />
                </div>
                <InputError class="mt-2" :message="form.errors.usuario" />
            </div>
            <div><InputLabel for="portal-email" value="Correo para iniciar sesión" /><TextInput id="portal-email" v-model="form.email" required type="email" autocomplete="username" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors.email" /></div>
            <div><InputLabel for="portal-password" value="Contraseña" /><TextInput id="portal-password" v-model="form.password" required type="password" autocomplete="new-password" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors.password" /></div>
            <div><InputLabel for="portal-password-confirmation" value="Confirmar contraseña" /><TextInput id="portal-password-confirmation" v-model="form.password_confirmation" required type="password" autocomplete="new-password" class="mt-1 block w-full" /><InputError class="mt-2" :message="form.errors.password_confirmation" /></div>
            <InputError :message="form.errors.token" />
            <PrimaryButton class="w-full justify-center py-3" :disabled="form.processing"><i class="fa-solid fa-user-check mr-2"></i>{{ form.processing ? 'Activando…' : 'Activar mi cuenta' }}</PrimaryButton>
        </form>
        <p class="mt-5 text-center text-sm text-gray-500">¿Ya activaste tu cuenta? <Link :href="route('login')" class="font-bold text-red-600 hover:underline">Iniciar sesión</Link></p>
    </GuestLayout>
</template>
