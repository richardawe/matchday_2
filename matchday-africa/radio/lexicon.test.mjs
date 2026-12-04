import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { normalise, markup, splitMarkup, toPhonemes, kokoroPhonemizer, loadLexicon, KOKORO_VOCAB } from './lexicon.mjs';

const LEX = { Salah: 'sˈɑːlə', Sarr: 'sˈɑː', 'Pape Matar Sarr': 'pˈeɪp mˈatə sˈɑː', Mané: 'manˈeɪ', "Côte d'Ivoire": 'kˈəʊt diːvwˈɑː', Kudus: 'kˈuːdʊs' };

test('versus for vs, vs. and a lone v between words, nowhere else', () => {
    assert.equal(normalise('Spurs vs Fulham'), 'Spurs versus Fulham');
    assert.equal(normalise('Spurs vs. Fulham'), 'Spurs versus Fulham');
    assert.equal(normalise('Spurs Vs Fulham'), 'Spurs versus Fulham');
    assert.equal(normalise('Spurs v Fulham'), 'Spurs versus Fulham');
    assert.equal(normalise('Spurs v. Fulham'), 'Spurs versus Fulham');
    assert.equal(normalise('Arsenal (h) v Chelsea'), 'Arsenal (h) versus Chelsea');
    for (const keep of ['Bv Fulham', 'Ryan V Smith', 'vsevolod', 'Canvas v', 'v Fulham', 'revs up', 'the v-shaped run']) {
        assert.equal(normalise(keep), keep, keep);
    }
});

test('score dashes become a pause, never "to"', () => {
    for (const score of ['2-1', '2 - 1', '2 – 1', '2–1', '2—1', '2 — 1']) assert.equal(normalise(`Arsenal ${score} Chelsea`), 'Arsenal 2 1 Chelsea');
});

test('minute marks are read as minutes', () => {
    assert.equal(normalise('Goal in the 45+2'), 'Goal in the 45 plus 2');
    assert.equal(normalise("Late goal, 90+4'!"), 'Late goal, 90 plus 4!');
    assert.equal(normalise("45+2' Salah"), '45 plus 2 Salah');
    assert.equal(normalise("Scored on 67'."), 'Scored on 67.');
    assert.equal(normalise("the 1990's"), "the 1990's");
});

test('lexicon words are wrapped whole and case-insensitively', () => {
    assert.equal(markup('salah scores', LEX), '[salah](/sˈɑːlə/) scores');
    assert.equal(markup('SALAH!', LEX), '[SALAH](/sˈɑːlə/)!');
    assert.equal(markup('Salahuddin and Sarri', LEX), 'Salahuddin and Sarri');
    assert.equal(markup('Abu-Salah', LEX), 'Abu-[Salah](/sˈɑːlə/)');
});

test('accents and multi-word entries, longest first', () => {
    assert.equal(markup('Mané and MANÉ', LEX), '[Mané](/manˈeɪ/) and [MANÉ](/manˈeɪ/)');
    assert.equal(markup('Manéa', LEX), 'Manéa');
    // A decomposed é (e + combining acute) still matches.
    assert.equal(markup('Mané', LEX), '[Mané](/manˈeɪ/)');
    assert.equal(markup('Côte d’Ivoire win', LEX), '[Côte d’Ivoire](/kˈəʊt diːvwˈɑː/) win');
    assert.equal(markup('cote d\'ivoire', LEX), 'cote d\'ivoire');
    assert.equal(markup('Pape Matar Sarr and Ismaïla Sarr', LEX), '[Pape Matar Sarr](/pˈeɪp mˈatə sˈɑː/) and Ismaïla [Sarr](/sˈɑː/)');
});

test('possessives keep the name and add the right ending', () => {
    assert.equal(markup("Salah's goal", LEX), "[Salah's](/sˈɑːləz/) goal");
    assert.equal(markup('Kudus’s shot', LEX), '[Kudus’s](/kˈuːdʊsɪz/) shot');
});

test('no double wrapping', () => {
    const once = markup('Salah and Mané', LEX);
    assert.equal(markup(once, LEX), once);
});

test('splitMarkup round-trips', () => {
    const text = markup('Salah, Mané and Pape Matar Sarr: 2 1 up.', LEX);
    const segments = splitMarkup(text);
    assert.deepEqual(segments.map((s) => s.word ?? null).filter(Boolean), ['Salah', 'Mané', 'Pape Matar Sarr']);
    assert.equal(segments.map((s) => (s.phonemes === undefined ? s.text : `[${s.word}](/${s.phonemes}/)`)).join(''), text);
    assert.deepEqual(splitMarkup('plain'), [{ text: 'plain' }]);
    assert.deepEqual(splitMarkup(''), []);
});

test('pronunciations.json is valid, sorted and only uses Kokoro symbols', async () => {
    const raw = readFileSync(new URL('./pronunciations.json', import.meta.url), 'utf8');
    const lexicon = await loadLexicon();
    const words = Object.keys(lexicon);
    assert.ok(words.length >= 40, 'seeded');
    assert.deepEqual(words, [...words].sort((a, b) => a.localeCompare(b, 'en')));
    assert.equal(raw, JSON.stringify(lexicon, null, 2) + '\n');
    for (const [word, phonemes] of Object.entries(lexicon)) {
        assert.ok(word.trim() === word && word.length > 1, word);
        assert.ok(typeof phonemes === 'string' && phonemes.trim() === phonemes && phonemes.length > 1, word);
        assert.match(phonemes, /[ˈ]/, `${word} has a primary stress`);
        assert.ok(!/[\[\]()/]/.test(phonemes), `${word} would break the markup`);
        for (const symbol of phonemes) assert.ok(KOKORO_VOCAB.has(symbol), `${word}: ${symbol} (U+${symbol.codePointAt(0).toString(16)}) is not in Kokoro's vocab`);
    }
    for (const required of ['Osimhen', 'Lookman', 'Iwobi', 'Kudus', 'Semenyo', 'Mbeumo', 'Ndidi', 'Chukwueze', 'Onana', 'Mané',
        'Sarr', 'Ouattara', 'Hakimi', 'Salah', 'Aina', 'Bassey', "Côte d'Ivoire", 'Senegal', 'Super Eagles']) {
        assert.ok(lexicon[required], required);
    }
});

test('lexicon segments are spoken as written, punctuation stays attached', async () => {
    const seen = [];
    const fake = async (text) => { seen.push(text); return text.trim().toUpperCase(); };
    assert.equal(await toPhonemes('Goal, Salah! Spurs v Fulham 2-1', LEX, fake), 'GOAL, sˈɑːlə! SPURS VERSUS FULHAM 2 1');
    assert.deepEqual(seen, ['Goal, ', '! Spurs versus Fulham 2 1']);
});

test('without lexicon words the phonemes equal kokoro-js generate() on the same text', async () => {
    const { KokoroTTS } = await import('kokoro-js');
    const kokoro = kokoroPhonemizer(KokoroTTS);
    // What kokoro-js's own generate() hands its tokenizer, captured without a model.
    const own = async (text) => {
        let phonemes;
        const tts = Object.create(KokoroTTS.prototype);
        tts.tokenizer = (p) => { phonemes = p; return { input_ids: null }; };
        tts.generate_from_ids = async () => null;
        await tts.generate(text, { voice: 'bm_george' });
        return phonemes;
    };
    const lexicon = await loadLexicon();
    for (const text of ['Arsenal 2 1 Chelsea. Shots 9 to 8.', 'Hear me, the armies meet! Let the drums speak.', 'Full time: Liverpool 2 0 Brighton (at Anfield).']) {
        const mine = await toPhonemes(text, lexicon, kokoro);
        assert.ok(mine.length > 10);
        assert.equal(mine, await own(text), text);
    }
    // With a lexicon word, only that word changes.
    const marked = await toPhonemes('Goal for Osimhen, at last.', lexicon, kokoro);
    assert.ok(marked.includes(lexicon.Osimhen + ','), marked);
    assert.ok(marked.startsWith((await own('Goal for')) + ' '), marked);
});
