<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import StatusMessage from '@/Components/StatusMessage.vue';
import TextInput from '@/Components/TextInput.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import SectionHeading from '@/Components/Site/SectionHeading.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { formatDate } from '@/utils/dates';

defineProps({
    releases: { type: Array, required: true },
    assets: { type: Array, required: true },
    edition: { type: Object, default: null },
    images: { type: Array, required: true },
    access: { type: Object, default: null }, // approved press in this browser
    contact: { type: String, default: '' },
});

const turnstile = ref(null);
const form = useForm({ name: '', outlet: '', email: '', website: '', message: '', credit: false, 'cf-turnstile-response': '' });

function submit() {
    form.post(route('press.request'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onFinish: () => turnstile.value?.reset(),
    });
}

const leave = () => router.post(route('press.leave'), {}, { preserveScroll: true });
</script>

<template>
    <PublicLayout>
        <PageHeader :eyebrow="$page.props.app.name" :title="$t('Press')" :lead="$t('Press releases, the press kit and high-resolution award-winning images for editorial coverage.')" />

        <div v-if="$page.props.flash.status" class="container-page pt-8">
            <StatusMessage :message="$page.props.flash.status" />
        </div>

        <!-- Access status -->
        <section class="border-b border-line">
            <div class="container-page flex flex-wrap items-center justify-between gap-4 py-6 text-sm">
                <p v-if="access" class="flex items-center gap-2">
                    <span class="size-2 rounded-full bg-green-600" aria-hidden="true"></span>
                    {{ $t('Signed in as press: :name, :outlet. Downloads available until :date. Each link works for :minutes minutes.', { name: access.name, outlet: access.outlet, date: formatDate(access.expiresAt), minutes: access.linkMinutes }) }}
                </p>
                <p v-else class="max-w-2xl text-muted">
                    {{ $t('Everyone can read the releases and see the images. Accredited media can download the high-resolution files after a quick approval —') }}
                    <a href="#request-access" class="text-ink underline underline-offset-4">{{ $t('request access') }}</a>.
                </p>
                <button v-if="access" type="button" class="text-muted underline underline-offset-4 hover:text-ink" @click="leave">{{ $t('Leave press access on this device') }}</button>
            </div>
        </section>

        <!-- Releases -->
        <section v-if="releases.length" class="container-page py-14 md:py-20">
            <SectionHeading :title="$t('Press releases')" />
            <ul class="divide-y divide-line border-y border-line" role="list">
                <li v-for="release in releases" :key="release.url">
                    <Link :href="release.url" class="group grid gap-2 py-6 md:grid-cols-[10rem_1fr] md:gap-8">
                        <time class="text-sm text-muted" :datetime="release.date">{{ formatDate(release.date) }}</time>
                        <span>
                            <span class="block font-serif text-2xl leading-snug group-hover:text-accent">{{ release.title }}</span>
                            <span v-if="release.excerpt" class="mt-1 block text-muted">{{ release.excerpt }}</span>
                        </span>
                    </Link>
                </li>
            </ul>
        </section>

        <!-- Award-winning images -->
        <section v-if="images.length" class="border-t border-line">
            <div class="container-page py-14 md:py-20">
                <SectionHeading
                    :eyebrow="edition.name"
                    :title="$t('Award-winning images')"
                    :lead="$t('High-resolution JPEGs (up to 4000 px). Editorial use in coverage of the awards; always with the credit shown.')"
                    :link-href="edition.url"
                    :link-label="$t('See the gallery')"
                />
                <ul class="grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-4" role="list">
                    <li v-for="entry in images" :key="entry.code">
                        <Link :href="entry.entryUrl" class="block overflow-hidden bg-line">
                            <GalleryPhoto v-if="entry.photo" :photo="entry.photo" sizes="(min-width: 1024px) 25vw, (min-width: 640px) 50vw, 100vw" img-class="aspect-[3/2] w-full object-cover" />
                        </Link>
                        <p class="mt-3 eyebrow text-accent">{{ entry.award?.title }}</p>
                        <p class="mt-1 font-serif text-lg leading-snug">{{ entry.title }}</p>
                        <p class="text-sm text-muted">{{ entry.credit }}</p>
                        <div v-if="entry.files[0]?.download" class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                            <svg class="size-4 text-muted" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z" /><path d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z" /></svg>
                            <a v-if="entry.files.length === 1" :href="entry.files[0].download" class="border border-ink px-3 py-1 font-medium hover:bg-ink hover:text-white" download>{{ $t('Download JPEG') }}</a>
                            <template v-else>
                                <a v-for="file in entry.files" :key="file.id" :href="file.download" class="border border-ink px-2.5 py-1 font-medium tabular-nums hover:bg-ink hover:text-white" download
                                   :aria-label="$t('Download image :n of :count', { n: file.position, count: entry.files.length })">{{ file.position }}</a>
                            </template>
                        </div>
                    </li>
                </ul>
            </div>
        </section>

        <!-- Press kit -->
        <section v-if="assets.length" class="border-t border-line">
            <div class="container-page py-14 md:py-20">
                <SectionHeading :title="$t('Press kit')" />
                <ul class="divide-y divide-line border-y border-line" role="list">
                    <li v-for="asset in assets" :key="asset.id" class="grid items-center gap-4 py-5 sm:grid-cols-[5rem_1fr_auto]">
                        <div class="flex size-20 items-center justify-center overflow-hidden bg-line text-xs font-semibold text-muted">
                            <img v-if="asset.preview" :src="asset.preview" :alt="asset.title" class="size-full object-cover" loading="lazy" width="80" height="80" />
                            <span v-else>{{ asset.type }}</span>
                        </div>
                        <div>
                            <p class="font-medium">{{ asset.title }} <span class="text-sm font-normal text-muted">· {{ asset.type }}, {{ asset.size }}</span></p>
                            <p v-if="asset.description" class="mt-1 text-sm text-muted">{{ asset.description }}</p>
                            <p v-if="asset.credit || asset.license" class="mt-1 text-xs text-muted">
                                <template v-if="asset.credit">{{ asset.credit }}</template>
                                <template v-if="asset.credit && asset.license"> · </template>
                                <template v-if="asset.license">{{ asset.license }}</template>
                            </p>
                        </div>
                        <a v-if="asset.download" :href="asset.download" class="inline-flex items-center justify-center border border-ink px-3 py-1.5 text-sm font-medium hover:bg-ink hover:text-white" download>{{ $t('Download') }}</a>
                        <span v-else class="text-sm text-muted">{{ $t('For approved press') }}</span>
                    </li>
                </ul>
            </div>
        </section>

        <!-- Request access -->
        <section v-if="!access" id="request-access" class="scroll-mt-20 border-t border-line bg-[#f2f0eb]">
            <div class="container-page grid gap-12 py-14 md:grid-cols-12 md:py-20">
                <div class="md:col-span-5">
                    <h2 class="font-serif text-4xl leading-tight font-medium tracking-tight">{{ $t('Request press access') }}</h2>
                    <p class="mt-4 text-muted">{{ $t('Tell us who you write for. Once our press team approves the request, you receive a personal link to the downloads by email.') }}</p>
                    <p v-if="contact" class="mt-6 text-sm text-muted">{{ $t('Questions:') }} <a :href="`mailto:${contact}`" class="text-ink underline underline-offset-4">{{ contact }}</a></p>
                </div>

                <form class="grid gap-4 sm:grid-cols-2 md:col-span-7" novalidate @submit.prevent="submit">
                    <div>
                        <InputLabel for="press-name" :value="$t('Your name')" />
                        <TextInput id="press-name" v-model="form.name" autocomplete="name" maxlength="120" required />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div>
                        <InputLabel for="press-outlet" :value="$t('Publication or outlet')" />
                        <TextInput id="press-outlet" v-model="form.outlet" autocomplete="organization" maxlength="160" required />
                        <InputError :message="form.errors.outlet" />
                    </div>
                    <div>
                        <InputLabel for="press-email" :value="$t('Work email')" />
                        <TextInput id="press-email" v-model="form.email" type="email" autocomplete="email" required />
                        <InputError :message="form.errors.email" />
                    </div>
                    <div>
                        <InputLabel for="press-website" :value="$t('Website (optional)')" />
                        <TextInput id="press-website" v-model="form.website" type="url" placeholder="https://" />
                        <InputError :message="form.errors.website" />
                    </div>
                    <div class="sm:col-span-2">
                        <InputLabel for="press-message" :value="$t('What are you working on? (optional)')" />
                        <textarea id="press-message" v-model="form.message" rows="3" maxlength="1000"
                            class="block w-full border border-line bg-white px-3 py-2 text-ink focus:border-ink focus:ring-0 focus:outline-none"></textarea>
                        <InputError :message="form.errors.message" />
                    </div>
                    <label class="flex items-start gap-3 text-sm sm:col-span-2">
                        <input v-model="form.credit" type="checkbox" class="mt-0.5 size-4 accent-[var(--color-ink)]" />
                        <span>{{ $t('I will use the images only for editorial coverage of the awards and always credit them as shown.') }}</span>
                    </label>
                    <InputError :message="form.errors.credit" class="sm:col-span-2" />
                    <div class="sm:col-span-2">
                        <TurnstileWidget ref="turnstile" v-model="form['cf-turnstile-response']" />
                        <InputError :message="form.errors['cf-turnstile-response']" />
                    </div>
                    <div class="sm:col-span-2">
                        <PrimaryButton :disabled="form.processing">{{ $t('Send request') }}</PrimaryButton>
                    </div>
                </form>
            </div>
        </section>
    </PublicLayout>
</template>
