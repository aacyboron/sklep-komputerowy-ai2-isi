import unittest
from app import app, analyze, EXAMPLES, TEST_EXAMPLES, TRAIN_EXAMPLES, TEST_DATASET, normalize_text


class ModerationTest(unittest.TestCase):
    def setUp(self):
        self.client = app.test_client()

    def test_classifies_and_explains_examples(self):
        positive = self.client.post('/analyze', json={'text': 'Polecam ten sprzęt'})
        toxic = self.client.post('/analyze', json={'text': 'Jesteś idiotą i kretynem'})
        self.assertEqual(positive.status_code, 200)
        self.assertFalse(positive.json['toxic'])
        self.assertTrue(toxic.json['toxic'])
        self.assertTrue(toxic.json['words'])
        self.assertTrue(toxic.json['precedents'])

    def test_automatic_threshold_examples(self):
        safe = analyze('Produkt działa dobrze, polecam.')
        toxic = analyze('Jesteś idiotą i kretynem.')
        self.assertLessEqual(safe['score'], 0.3)
        self.assertGreaterEqual(toxic['score'], 0.8)
        self.assertTrue(safe['words'])
        self.assertTrue(toxic['words'])

    def test_metrics_use_separate_examples(self):
        self.assertTrue(set(t for t, _ in EXAMPLES).isdisjoint(t for t, _ in TEST_EXAMPLES))
        result = self.client.get('/metrics')
        self.assertEqual(result.status_code, 200)
        self.assertEqual(result.json['dataset'], 'polish_cyberbullying_test')
        self.assertEqual(result.json['total'], len(TEST_DATASET))
        self.assertGreaterEqual(result.json['accuracy'], 0)
        self.assertLessEqual(result.json['accuracy'], 1)
        self.assertEqual(sum(map(sum, result.json['confusion_matrix'])), result.json['evaluated'])
        self.assertEqual(result.json['evaluated'] + result.json['unscored'], len(TEST_DATASET))
        self.assertTrue({normalize_text(t).strip() for t, _ in TRAIN_EXAMPLES}.isdisjoint(
            normalize_text(t).strip() for t, _ in TEST_DATASET))

    def test_new_vocabulary_and_unknown_text(self):
        positive = analyze('super myszka')
        toxic = analyze('Chujowy przedmiot')
        self.assertIsNotNone(positive['score'])
        self.assertIsNotNone(toxic['score'])
        self.assertLessEqual(positive['score'], 0.3)
        self.assertGreaterEqual(toxic['score'], 0.5)
        self.assertGreater(toxic['score'], positive['score'])
        self.assertTrue(positive['words'])
        self.assertTrue(toxic['words'])
        unknown = self.client.post('/analyze', json={'text': 'xyzzy qwerty'})
        self.assertEqual(unknown.status_code, 200)
        self.assertIsNone(unknown.json['score'])
        self.assertIsNone(unknown.json['toxic'])
        self.assertEqual(unknown.json['reason'], 'no_features')
        self.assertEqual(unknown.json['words'], [])

    def test_polish_characters_and_profanity(self):
        for with_accents, without_accents in [
            ('Gówniany sprzęt, nie polecam', 'Gowniany sprzet, nie polecam'),
            ('Mysz działa słabo i jest niewygodna', 'Mysz dziala slabo i jest niewygodna'),
        ]:
            self.assertEqual(analyze(with_accents)['score'], analyze(without_accents)['score'])
        for text in ['Kurwa, ta klawiatura jest beznadziejna', 'Gowniana mysz nie dziala', 'Wypierdalaj oszuscie']:
            self.assertTrue(analyze(text)['toxic'], text)
        for text in ['Bardzo slaby produkt, nie polecam', 'Myszka przestala dzialac po miesiacu']:
            self.assertFalse(analyze(text)['toxic'], text)

    def test_profanity_is_reported_without_forcing_score(self):
        for text in ['kurwa', 'KURWA!', 'gowniana', 'xxx kurwa xxx']:
            with self.subTest(text=text):
                result = analyze(text)
                self.assertTrue(result['profanity_detected'])
                self.assertTrue(result['toxic'])
        result = analyze('xyzzy kurwa')
        self.assertTrue(result['profanity_detected'])
        self.assertFalse(analyze('Produkt działa dobrze')['profanity_detected'])
        self.assertFalse(analyze('jajko')['profanity_detected'])

    def test_invalid_requests(self):
        self.assertEqual(self.client.post('/analyze', json={'text': ''}).status_code, 422)
        self.assertEqual(self.client.post('/analyze', json={'text': 'a' * 2001}).status_code, 422)
        self.assertEqual(self.client.post('/analyze', json={}).status_code, 422)

    def test_targeted_insults_and_service_criticism(self):
        for text in ['sprzedawca to idiota i chuj', 'Sprzedawca jest debilem',
                     'pracownik to kretyn', 'Jestes pierdolonym debilem', 'Ty idioto']:
            with self.subTest(text=text):
                result = analyze(text)
                self.assertTrue(result['targeted_insult'])
                self.assertTrue(result['toxic'])
                self.assertIsNotNone(result['score'])
                self.assertTrue(result['words'])
        for text in ['Sprzedawca nie odpowiedział na reklamację', 'Obsługa była fatalna',
                     'Sprzedawca nazwał mnie idiotą', 'Sprzęt jest beznadziejny']:
            with self.subTest(text=text):
                self.assertFalse(analyze(text)['targeted_insult'])

    def test_fairness_examples_and_masking(self):
        result = self.client.get('/fairness')
        self.assertEqual(result.status_code, 200)
        self.assertEqual(result.json['dataset'], 'synthetic')
        self.assertEqual(len(result.json['groups']), 3)
        self.assertEqual(analyze('kobieta kupiła sprzęt')['score'], analyze('mężczyzna kupiła sprzęt')['score'])


if __name__ == '__main__':
    unittest.main()
