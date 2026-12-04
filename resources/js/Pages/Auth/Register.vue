<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const form = useForm({ name:'', email:'', password:'', password_confirmation:'' });
const submit = () => form.post(route('register'), { onFinish:()=>form.reset('password','password_confirmation') });
</script>

<template>
    <GuestLayout>
        <Head title="Crear cuenta" />
        <div class="mb-6 text-center">
            <div class="mx-auto mb-3 flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-red-100 to-emerald-100 text-red-600"><i class="fa-solid fa-user-plus"></i></div>
            <h1 class="text-2xl font-black text-gray-900">Crea tu cuenta</h1>
            <p class="mt-1 text-sm text-gray-500">Regístrate para acceder a MRJUEGOZ.</p>
        </div>

        <form class="space-y-4" @submit.prevent="submit">
            <div><InputLabel for="name" value="Nombre"/><TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full focus:border-red-500 focus:ring-red-500" required autofocus autocomplete="name"/><InputError class="mt-2" :message="form.errors.name"/></div>
            <div><InputLabel for="email" value="Correo"/><TextInput id="email" v-model="form.email" type="email" class="mt-1 block w-full focus:border-red-500 focus:ring-red-500" required autocomplete="username"/><InputError class="mt-2" :message="form.errors.email"/></div>
            <div><InputLabel for="password" value="Contraseña"/><TextInput id="password" v-model="form.password" type="password" class="mt-1 block w-full focus:border-red-500 focus:ring-red-500" required autocomplete="new-password"/><InputError class="mt-2" :message="form.errors.password"/></div>
            <div><InputLabel for="password_confirmation" value="Confirmar contraseña"/><TextInput id="password_confirmation" v-model="form.password_confirmation" type="password" class="mt-1 block w-full focus:border-red-500 focus:ring-red-500" required autocomplete="new-password"/><InputError class="mt-2" :message="form.errors.password_confirmation"/></div>
            <button type="submit" class="flex w-full items-center justify-center rounded-xl bg-gradient-to-r from-red-600 via-red-500 to-emerald-600 px-5 py-3 font-black text-white shadow-lg shadow-red-500/20 transition hover:-translate-y-0.5 hover:shadow-xl disabled:cursor-wait disabled:opacity-60" :disabled="form.processing"><i class="fa-solid fa-user-plus mr-2"></i>{{form.processing?'Creando cuenta…':'Registrarme'}}</button>
        </form>

        <div class="mt-5 text-center text-sm text-gray-600">¿Ya tienes una cuenta? <Link :href="route('login')" class="font-black text-red-600 hover:underline">Iniciar sesión</Link></div>
    </GuestLayout>
</template>
