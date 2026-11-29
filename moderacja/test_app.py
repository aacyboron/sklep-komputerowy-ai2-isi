import unittest
from app import app, analyze, EXAMPLES, TEST_EXAMPLES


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
        self.assertEqual(result.json['dataset'], 'synthetic_holdout')
        self.assertEqual(result.json['total'], len(TEST_EXAMPLES))
        self.assertGreaterEqual(result.json['accuracy'], 0)
        self.assertLessEqual(result.json['accuracy'], 1)
        self.assertEqual(sum(map(sum, result.json['confusion_matrix'])), len(TEST_EXAMPLES))

    def test_invalid_requests(self):
        self.assertEqual(self.client.post('/analyze', json={'text': ''}).status_code, 422)
        self.assertEqual(self.client.post('/analyze', json={'text': 'a' * 2001}).status_code, 422)
        self.assertEqual(self.client.post('/analyze', json={}).status_code, 422)

    def test_fairness_examples_and_masking(self):
        result = self.client.get('/fairness')
        self.assertEqual(result.status_code, 200)
        self.assertEqual(result.json['dataset'], 'synthetic')
        self.assertEqual(len(result.json['groups']), 3)
        self.assertEqual(analyze('kobieta kupiła sprzęt')['score'], analyze('mężczyzna kupiła sprzęt')['score'])


if __name__ == '__main__':
    unittest.main()
