import { computed, onMounted, ref, toValue, watch } from 'vue';
import { RIGHT, WRONG } from '../utils/expansionSample';

const PREFIX = 'wowplanet-expansion-sample:';

const isAnswer = (value) => value === RIGHT || value === WRONG;

function parse(stored) {
    try {
        return Object.fromEntries(Object.entries(JSON.parse(stored) ?? {}).filter(([, value]) => isAnswer(value)));
    } catch {
        return {};
    }
}

const dateOf = (key) => Date.parse(key.slice(key.indexOf(':', PREFIX.length) + 1));

// The browser can go back to an older report: the answers of a newer one must survive it.
function forgetOlderReports(key) {
    const stored = Array.from({ length: localStorage.length }, (_, index) => localStorage.key(index));

    stored.filter((name) => name.startsWith(PREFIX) && dateOf(name) < dateOf(key)).forEach((name) => localStorage.removeItem(name));
}

/**
 * The answers given on the sample of a report. They stay in the browser, and are never sent.
 */
export function useSampleAnswers(report) {
    const answers = ref({});
    const isKept = ref(true);

    // The date comes with the identifier: a database made again numbers its reports from 1.
    const key = computed(() => {
        const current = toValue(report);

        return current ? `${PREFIX}${current.id}:${current.createdAt}` : null;
    });

    // Storage throws when it is blocked or full: the answers then live as long as the page.
    function attempt(action) {
        try {
            action();
            isKept.value = true;
        } catch {
            isKept.value = false;
        }
    }

    // Written even when empty: a full storage only shows on a write.
    function store() {
        localStorage.setItem(key.value, JSON.stringify(answers.value));

        if (Object.keys(answers.value).length === 0) {
            localStorage.removeItem(key.value);
        }
    }

    function open() {
        answers.value = {};

        if (key.value === null) {
            return;
        }

        attempt(() => {
            forgetOlderReports(key.value);
            answers.value = parse(localStorage.getItem(key.value));
            store();
        });
    }

    // Another tab may have answered since: what the browser keeps is the last word.
    function latest() {
        try {
            return isKept.value ? parse(localStorage.getItem(key.value)) : answers.value;
        } catch {
            return answers.value;
        }
    }

    function answer(element, value) {
        const { [element]: previous, ...others } = latest();
        answers.value = previous === value ? others : { ...others, [element]: value };

        attempt(store);
    }

    onMounted(open);
    watch(key, open);

    return { answers, isKept, answer };
}
