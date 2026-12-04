// How the Griot says names. kokoro-js 1.2.1 has no `[Word](/phonemes/)` markup of its own (its normaliser turns
// "(" into "«"), so the speaker does it here: football fixes (normalise), lexicon words wrapped in the markup
// (markup), the markup split into segments (splitMarkup), plain segments phonemised by kokoro-js itself and
// lexicon segments taken as written (toPhonemes). With no lexicon word in the text the phonemes are exactly the
// ones kokoro-js's own generate() would have made. The words and their phonemes live in pronunciations.json.
import { readFile } from 'node:fs/promises';

// Kokoro-82M's phoneme vocabulary (hexgrad/Kokoro-82M config.json "vocab", the same ids as the ONNX tokenizer.json).
// Anything outside it is silently dropped by the tokenizer, so lexicon entries may only use these symbols.
export const KOKORO_VOCAB = new Set([
    ';', ':', ',', '.', '!', '?', '—', '…', '"', '(', ')', '“', '”', ' ', '\u0303', 'ʣ', 'ʥ', 'ʦ', 'ʨ', 'ᵝ', '\uAB67',
    'A', 'I', 'O', 'Q', 'S', 'T', 'W', 'Y', 'ᵊ',
    'a', 'b', 'c', 'd', 'e', 'f', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p', 'q', 'r', 's', 't', 'u', 'v', 'w', 'x', 'y', 'z',
    'ɑ', 'ɐ', 'ɒ', 'æ', 'β', 'ɔ', 'ɕ', 'ç', 'ɖ', 'ð', 'ʤ', 'ə', 'ɚ', 'ɛ', 'ɜ', 'ɟ', 'ɡ', 'ɥ', 'ɨ', 'ɪ', 'ʝ', 'ɯ', 'ɰ',
    'ŋ', 'ɳ', 'ɲ', 'ɴ', 'ø', 'ɸ', 'θ', 'œ', 'ɹ', 'ɾ', 'ɻ', 'ʁ', 'ɽ', 'ʂ', 'ʃ', 'ʈ', 'ʧ', 'ʊ', 'ʋ', 'ʌ', 'ɣ', 'ɤ', 'χ',
    'ʎ', 'ʒ', 'ʔ', 'ˈ', 'ˌ', 'ː', 'ʰ', 'ʲ', '↓', '→', '↗', '↘', 'ᵻ',
]);

const WORD = '[\\p{L}\\p{N}]';
const MARKUP = /\[([^\]]+)\]\(\/([^/)]+)\/\)/g;

export async function loadLexicon(file = new URL('./pronunciations.json', import.meta.url)) {
    return JSON.parse(await readFile(file, 'utf8'));
}

/** Football text fixes before speaking: "vs"/"v" → "versus", score dashes → a pause, "45+2'" → "45 plus 2". */
export function normalise(text) {
    return String(text)
        .replace(new RegExp(`(?<!${WORD})vs\\.?(?!${WORD})`, 'giu'), 'versus')
        // A lone lower-case "v" between two words ("Spurs v Fulham"); a capital V may be an initial.
        .replace(new RegExp(`(?<=${WORD}[)'’.]?\\s+)v\\.?(?=\\s+${WORD})`, 'gu'), 'versus')
        .replace(/(\d+)\s*\+\s*(\d+)['’′]?/g, '$1 plus $2')
        .replace(new RegExp(`(\\d)['’′](?!${WORD})`, 'gu'), '$1')
        // "2-1" is a score, said "2 1" (kokoro-js would otherwise read it as "2 to 1").
        .replace(/(\d)\s*[–—-]\s*(\d)/g, '$1 $2');
}

const key = (word) => word.normalize('NFC').toLowerCase().replace(/’/g, "'").replace(/\s+/g, ' ');

/** The possessive ending after a name: "Salah's" → z, "Hakimi's" → z, "Kudus's" → ɪz. */
function possessive(phonemes) {
    const last = phonemes.replace(/[ˈˌː]/g, '').at(-1);
    if ('szʃʒ'.includes(last) || /(tʃ|dʒ)$/.test(phonemes)) return phonemes + 'ɪz';
    return phonemes + ('ptkfθ'.includes(last) ? 's' : 'z');
}

function pattern(lexicon) {
    const words = Object.keys(lexicon).sort((a, b) => b.length - a.length || a.localeCompare(b));
    if (!words.length) return null;
    const alternatives = words.map((word) => word.normalize('NFC')
        .replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/['’]/g, "['’]").replace(/\s+/g, '\\s+'));
    return new RegExp(`(?<!${WORD})(?:${alternatives.join('|')})(?:['’]s)?(?!${WORD})`, 'giu');
}

/** Wrap every lexicon word (case-insensitive, whole words, longest first) as [Word](/phonemes/). */
export function markup(text, lexicon) {
    const find = pattern(lexicon);
    if (!find) return text;
    const table = new Map(Object.entries(lexicon).map(([word, phonemes]) => [key(word), phonemes]));
    // Leave what is already marked up alone.
    return splitMarkup(String(text).normalize('NFC')).map((segment) => {
        if (segment.phonemes !== undefined) return `[${segment.word}](/${segment.phonemes}/)`;
        return segment.text.replace(find, (match) => {
            const owner = /['’]s$/i.test(match) && !table.has(key(match));
            const word = owner ? match.slice(0, -2) : match;
            const phonemes = table.get(key(word));
            return `[${match}](/${owner ? possessive(phonemes) : phonemes}/)`;
        });
    }).join('');
}

/** Split marked-up text into [{text}] and [{word, phonemes}] segments, in order. */
export function splitMarkup(text) {
    const segments = [];
    let at = 0;
    for (const m of String(text).matchAll(MARKUP)) {
        if (m.index > at) segments.push({ text: text.slice(at, m.index) });
        segments.push({ word: m[1], phonemes: m[2] });
        at = m.index + m[0].length;
    }
    if (at < text.length) segments.push({ text: text.slice(at) });
    return segments;
}

/**
 * Phonemes for plain text exactly as kokoro-js 1.2.1 makes them inside generate() (its normaliser, espeak "en"
 * for British voices, its clean-up for lang 'b'): generate() runs on a stand-in whose tokenizer only records the
 * phoneme string, so no model is needed and nothing is copied out of kokoro-js that could drift from it.
 */
export function kokoroPhonemizer(KokoroTTS, voice = 'bm_george') {
    return async (text) => {
        let phonemes = '';
        const probe = Object.create(KokoroTTS.prototype);
        probe.tokenizer = (p) => { phonemes = p; return { input_ids: null }; };
        probe.generate_from_ids = async () => null;
        await KokoroTTS.prototype.generate.call(probe, text, { voice });
        return phonemes;
    };
}

const PUNCTUATION = /^[;:,.!?—…"“”«»)]/;

/** Text → the phoneme string Kokoro speaks: normalise, mark up lexicon words, phonemise the rest. */
export async function toPhonemes(text, lexicon, phonemize) {
    const parts = [];
    for (const segment of splitMarkup(markup(normalise(text), lexicon))) {
        const phonemes = segment.phonemes ?? (segment.text.trim() ? await phonemize(segment.text) : '');
        if (!phonemes) continue;
        parts.push(parts.length && !PUNCTUATION.test(phonemes) ? ' ' + phonemes : phonemes);
    }
    return parts.join('');
}
