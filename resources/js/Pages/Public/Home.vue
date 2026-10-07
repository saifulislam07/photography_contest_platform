<script setup>
import AboutSection from '@/Components/Home/AboutSection.vue';
import CategoriesSection from '@/Components/Home/CategoriesSection.vue';
import CountdownSection from '@/Components/Home/CountdownSection.vue';
import FaqSection from '@/Components/Home/FaqSection.vue';
import FeesSection from '@/Components/Home/FeesSection.vue';
import HeroSection from '@/Components/Home/HeroSection.vue';
import JudgingSection from '@/Components/Home/JudgingSection.vue';
import JurySection from '@/Components/Home/JurySection.vue';
import NotifySection from '@/Components/Home/NotifySection.vue';
import PrizesSection from '@/Components/Home/PrizesSection.vue';
import TimelineSection from '@/Components/Home/TimelineSection.vue';
import VotingBand from '@/Components/Home/VotingBand.vue';
import WinnersSection from '@/Components/Home/WinnersSection.vue';
import SponsorStrip from '@/Components/Site/SponsorStrip.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

// Section key (config/home.php) → component. Which sections appear, and in which
// order, is decided on the server per edition phase — no phase logic here.
const registry = {
    hero: HeroSection,
    about: AboutSection,
    countdown: CountdownSection,
    categories: CategoriesSection,
    prizes: PrizesSection,
    jury: JurySection,
    fees: FeesSection,
    faq: FaqSection,
    notify: NotifySection,
    judging: JudgingSection,
    timeline: TimelineSection,
    winners: WinnersSection,
};

// Which page props each section receives (sections without an entry need none).
const sectionProps = {
    hero: ['hero'],
    about: ['about'],
    countdown: ['countdown'],
    categories: ['categories'],
    prizes: ['overallPrizes', 'categoryPrizes'],
    jury: ['jury'],
    fees: ['timeline'],
    timeline: ['timeline'],
    faq: ['faqGroups'],
    winners: ['winners'],
};

const props = defineProps({
    sections: { type: Array, required: true },
    hero: { type: Object, default: null },
    about: { type: String, default: null },
    countdown: { type: Object, default: null },
    categories: { type: Array, default: () => [] },
    overallPrizes: { type: Array, default: () => [] },
    categoryPrizes: { type: Array, default: () => [] },
    jury: { type: Array, default: () => [] },
    timeline: { type: Array, default: () => [] },
    faqGroups: { type: Array, default: () => [] },
    winners: { type: Object, default: null },
});

const propsFor = (section) => Object.fromEntries((sectionProps[section] ?? []).map((name) => [name, props[name]]));
</script>

<template>
    <PublicLayout>
        <template v-for="(section, i) in sections" :key="section">
            <component :is="registry[section]" v-bind="propsFor(section)" />
            <!-- A People's Choice vote is open (Phase 22): right below the first section. -->
            <VotingBand v-if="i === 0 && $page.props.peoplesChoice" :vote="$page.props.peoplesChoice" />
        </template>
        <SponsorStrip placement="home_strip" />
    </PublicLayout>
</template>
