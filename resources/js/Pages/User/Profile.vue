<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import CountrySelect from '@/Components/CountrySelect.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import UserLayout from '@/Layouts/UserLayout.vue';

const props = defineProps({
    profile: { type: Object, required: true },
    completeness: { type: Number, required: true },
    checklist: { type: Array, required: true },
    countries: { type: Object, required: true },
});

const preview = ref(props.profile.avatarUrl);
const form = useForm({
    display_name: props.profile.displayName ?? '',
    country: props.profile.country ?? '',
    city: props.profile.city ?? '',
    bio: props.profile.bio ?? '',
    website: props.profile.website ?? '',
    instagram: props.profile.instagram ?? '',
    date_of_birth: props.profile.dateOfBirth ?? '',
    phone: props.profile.phone ?? '',
    show_in_gallery: props.profile.showInGallery ?? true,
    avatar: null,
    remove_avatar: false,
});

function pickAvatar(event) {
    const file = event.target.files[0];
    form.avatar = file ?? null;
    form.remove_avatar = false;
    preview.value = file ? URL.createObjectURL(file) : props.profile.avatarUrl;
}

function removeAvatar() {
    form.avatar = null;
    form.remove_avatar = true;
    preview.value = null;
}

function submit() {
    form.post(route('account.profile.update'), { preserveScroll: true, forceFormData: true });
}
</script>

<template>
    <UserLayout :title="$t('Profile')">
        <div class="grid gap-6 lg:grid-cols-3">
            <form class="space-y-6 lg:col-span-2" novalidate @submit.prevent="submit">
                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="font-semibold">{{ $t('Photo') }}</h2>
                    <div class="mt-4 flex items-center gap-5">
                        <img v-if="preview" :src="preview" alt="" class="h-20 w-20 rounded-full object-cover" />
                        <div v-else class="flex h-20 w-20 items-center justify-center rounded-full bg-gray-100 font-serif text-2xl text-muted" aria-hidden="true">
                            {{ $page.props.auth.user.name.charAt(0) }}
                        </div>
                        <div class="space-y-2 text-sm">
                            <label class="inline-block cursor-pointer rounded-md border border-line px-3 py-2 hover:bg-gray-50">
                                {{ $t('Upload photo') }}
                                <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pickAvatar" />
                            </label>
                            <button v-if="preview" type="button" class="ml-3 text-muted underline" @click="removeAvatar">{{ $t('Remove') }}</button>
                            <p class="text-xs text-muted">{{ $t('Square JPEG, PNG or WebP, at least 200 × 200 px, up to 5 MB.') }}</p>
                            <InputError :message="form.errors.avatar" />
                        </div>
                    </div>
                </section>

                <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
                    <h2 class="font-semibold sm:col-span-2">{{ $t('About you') }}</h2>
                    <div>
                        <InputLabel for="display_name" :value="$t('Display name')" />
                        <TextInput id="display_name" v-model="form.display_name" maxlength="120" />
                        <p class="mt-1 text-xs text-muted">{{ $t('Shown with your work if you win. Defaults to your name.') }}</p>
                        <InputError :message="form.errors.display_name" />
                    </div>
                    <div>
                        <InputLabel for="country" :value="$t('Country')" />
                        <CountrySelect id="country" v-model="form.country" :countries="countries" />
                        <InputError :message="form.errors.country" />
                    </div>
                    <div>
                        <InputLabel for="city" :value="$t('City')" />
                        <TextInput id="city" v-model="form.city" autocomplete="address-level2" maxlength="120" />
                        <InputError :message="form.errors.city" />
                    </div>
                    <div>
                        <InputLabel for="date_of_birth" :value="$t('Date of birth')" />
                        <TextInput id="date_of_birth" v-model="form.date_of_birth" type="date" autocomplete="bday" />
                        <p class="mt-1 text-xs text-muted">{{ $t('Needed for youth categories and age rules. Never shown publicly.') }}</p>
                        <InputError :message="form.errors.date_of_birth" />
                    </div>
                    <div class="sm:col-span-2">
                        <InputLabel for="bio" :value="$t('Short bio')" />
                        <textarea
                            id="bio"
                            v-model="form.bio"
                            rows="4"
                            maxlength="1000"
                            class="block w-full rounded-md border border-line bg-white px-3 py-2 text-ink shadow-sm focus:border-accent focus:ring-2 focus:ring-accent/30 focus:outline-none"
                        />
                        <p class="mt-1 text-right text-xs text-muted">{{ form.bio.length }}/1000</p>
                        <InputError :message="form.errors.bio" />
                    </div>
                </section>

                <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
                    <h2 class="font-semibold sm:col-span-2">{{ $t('Links and contact') }}</h2>
                    <div>
                        <InputLabel for="website" :value="$t('Website')" />
                        <TextInput id="website" v-model="form.website" type="url" placeholder="https://" autocomplete="url" />
                        <InputError :message="form.errors.website" />
                    </div>
                    <div>
                        <InputLabel for="instagram" :value="$t('Instagram')" />
                        <TextInput id="instagram" v-model="form.instagram" placeholder="@yourname" />
                        <InputError :message="form.errors.instagram" />
                    </div>
                    <div>
                        <InputLabel for="phone" :value="$t('Phone')" />
                        <TextInput id="phone" v-model="form.phone" type="tel" autocomplete="tel" />
                        <p class="mt-1 text-xs text-muted">{{ $t('Only used to reach winners. Never shown publicly.') }}</p>
                        <InputError :message="form.errors.phone" />
                    </div>
                </section>

                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="font-semibold">{{ $t('Public display') }}</h2>
                    <label class="mt-3 flex cursor-pointer items-start gap-3 text-sm">
                        <input v-model="form.show_in_gallery" type="checkbox" class="mt-0.5 size-4 accent-[var(--color-ink)]" />
                        <span>
                            <span class="font-medium">{{ $t('Show my name, country and short bio with my photographs') }}</span>
                            <span class="mt-1 block text-muted">
                                {{ $t('If your work wins an award or reaches the final, it appears in the public winners gallery and may be sent to the press. With this ticked, it is credited to your display name with your country and bio. Untick it and your photographs are shown without your name. Your email, phone and date of birth are never shown.') }}
                            </span>
                        </span>
                    </label>
                    <InputError :message="form.errors.show_in_gallery" />
                </section>

                <div class="max-w-xs">
                    <PrimaryButton :disabled="form.processing">{{ $t('Save profile') }}</PrimaryButton>
                </div>
            </form>

            <aside class="h-fit rounded-xl border border-line bg-white p-5">
                <h2 class="font-semibold">{{ $t('Profile :percent% complete', { percent: completeness }) }}</h2>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-100" role="progressbar" :aria-valuenow="completeness" aria-valuemin="0" aria-valuemax="100">
                    <div class="h-full rounded-full bg-accent" :style="{ width: `${completeness}%` }" />
                </div>
                <ul class="mt-4 space-y-2 text-sm">
                    <li v-for="item in checklist" :key="item.key" class="flex items-center gap-2">
                        <span :class="item.done ? 'text-green-700' : 'text-muted'" aria-hidden="true">{{ item.done ? '✓' : '○' }}</span>
                        <span :class="item.done ? '' : 'text-muted'">{{ item.label }}</span>
                        <span class="sr-only">{{ item.done ? $t('done') : $t('missing') }}</span>
                    </li>
                </ul>
            </aside>
        </div>
    </UserLayout>
</template>
