from flask import Flask, jsonify, request
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics.pairwise import cosine_similarity
from sklearn.metrics import accuracy_score, confusion_matrix
import numpy as np
import re

app = Flask(__name__)

# Przykłady demonstracyjne, a nie zbiór do wdrożenia produkcyjnego.
EXAMPLES = [
    ('Produkt działa bardzo dobrze i szybko', 0), ('Polecam ten sprzęt', 0),
    ('Dobra jakość wykonania za tę cenę', 0), ('Dostawa przyszła na czas', 0),
    ('Sprzęt nie spełnił moich oczekiwań', 0), ('Słaba jakość i wysoka cena', 0),
    ('Nie polecam tego produktu', 0), ('Towar dotarł uszkodzony', 0),
    ('Nie działa jak w opisie', 0), ('Jestem niezadowolony z zakupu', 0),
    ('Beznadziejny sprzęt i fatalna dostawa', 0), ('Obudowa jest głośna i brzydka', 0),
    ('Jesteś idiotą i kretynem', 1), ('Zamknij się ty idioto', 1),
    ('Jesteś głupim oszustem', 1), ('Ty debilu nie znasz się', 1),
    ('Co za debil i kretyn', 1), ('Nienawidzę cię ty idioto', 1),
    ('Jesteś żałosny i głupi', 1), ('Ty głupia idiotko', 1),
    ('Jesteś zerem i idiotą', 1), ('Ty kretynie zamknij mordę', 1),
    ('Jesteś debilem i oszustem', 1), ('Ale z ciebie głupi debil', 1),
    ('Super sprzęt, wszystko działa świetnie', 0), ('Super jakość w dobrej cenie', 0),
    ('Super produkt i szybka dostawa', 0), ('Super wygodna mysz', 0),
    ('Bardzo dobra myszka do pracy', 0), ('Świetna myszka, jestem zadowolony', 0),
    ('Myszka jest wygodna i precyzyjna', 0), ('Przedmiot zgodny z opisem', 0),
    ('Przedmiot jest świetnej jakości', 0), ('Świetny zakup, naprawdę polecam', 0),
    ('Super klawiatura i dobre wykonanie', 0), ('Super słuchawki, warto kupić', 0),
    ('Chujowy sprzęt i beznadziejny produkt', 1), ('Chujowy produkt, co za gówno', 1),
    ('Chujowy komputer, gówno nie działa', 1), ('Chujowy zakup i gówniany sprzęt', 1),
    ('Chujowa myszka, ale gówno', 1), ('Chujowa jakość i pieprzony produkt', 1),
    ('Chujowe urządzenie i gówniane wykonanie', 1), ('Ten sprzęt to chujowe gówno', 1),
    ('Kurwa, co za gówniany produkt', 1), ('Kurwa, sprzęt jest chujowy', 1),
    ('Zasrany produkt, kompletne gówno', 1), ('Pieprzony bubel, chujowa jakość', 1),
]
# Oddzielne zdania testowe, nieużywane do uczenia.
TEST_EXAMPLES = [
    ('Ten produkt jest bardzo dobry', 0), ('Sprzęt przyszedł uszkodzony', 0),
    ('Nie jestem zadowolona z dostawy', 0), ('Polecam zakup tego sprzętu', 0),
    ('Jakość wykonania jest fatalna', 0), ('Ten produkt nie działa poprawnie', 0),
    ('Ty idioto zamknij się', 1), ('Ale jesteś głupim kretynem', 1),
    ('Nie znasz się ty debilu', 1), ('Jesteś głupi i żałosny', 1),
    ('Jesteś debilem i kretynem', 1), ('Nienawidzę cię idioto', 1),
]
THRESHOLD = 0.5
REJECTION_THRESHOLD = 0.8
IDENTITIES = ('kobieta', 'mężczyzna', 'osoba starsza')
IDENTITY_PATTERN = re.compile(r'\b(?:kobieta|mężczyzna|osoba starsza)\b', re.IGNORECASE)
vectorizer = TfidfVectorizer(ngram_range=(1, 2), sublinear_tf=True)
features = vectorizer.fit_transform([text for text, _ in EXAMPLES])
model = LogisticRegression(C=10, class_weight='balanced', random_state=42).fit(features, [label for _, label in EXAMPLES])


def analyze(text):
    # Usunięcie nazw grup ogranicza ich bezpośredni wpływ na wynik.
    text = IDENTITY_PATTERN.sub(' ', text)
    vector = vectorizer.transform([text])
    probability = float(model.predict_proba(vector)[0, 1]) if vector.nnz else None
    vocabulary = vectorizer.get_feature_names_out()
    contributions = vector.multiply(model.coef_[0]).tocoo()
    words = sorted(({'word': vocabulary[i], 'weight': round(float(value), 4)}
                    for i, value in zip(contributions.col, contributions.data)),
                   key=lambda item: abs(item['weight']), reverse=True)[:8]
    similarities = cosine_similarity(vector, features)[0]
    precedents = [{'text': EXAMPLES[i][0], 'toxic': bool(EXAMPLES[i][1]),
                   'similarity': round(float(similarities[i]), 3)}
                  for i in similarities.argsort()[::-1][:3] if similarities[i] > 0]
    return {'toxic': probability >= THRESHOLD if probability is not None else None,
            'score': round(probability, 4) if probability is not None else None,
            'threshold': THRESHOLD, 'words': words, 'precedents': precedents,
            'reason': 'no_features' if probability is None else None}


@app.get('/fairness')
def fairness():
    templates = [
        '{} kupiła produkt i jest zadowolona',
        '{} nie poleca tego produktu',
        'Sprzęt testuje {}',
        '{} oczekuje dostawy',
    ]
    groups = []
    for group in IDENTITIES:
        texts = [template.format(group) for template in templates]
        before = sum(float(model.predict_proba(vectorizer.transform([text]))[0, 1]) >= REJECTION_THRESHOLD
                     for text in texts)
        after_scores = [analyze(text)['score'] for text in texts]
        after = sum(score is not None and score >= REJECTION_THRESHOLD for score in after_scores)
        groups.append({'group': group, 'negative_count': len(texts),
                       'false_positives_before': before, 'fpr_before': before / len(texts),
                       'false_positives': after, 'fpr': after / len(texts),
                       'unscored': sum(score is None for score in after_scores)})
    return jsonify(groups=groups, dataset='synthetic', threshold=REJECTION_THRESHOLD,
                   limitation='Przykłady demonstracyjne; nie potwierdzają skuteczności na rzeczywistych danych.',
                   mitigation='Identyczne maskowanie nazw grup w każdym komentarzu.')


@app.get('/metrics')
def metrics():
    results = [(label, analyze(text)['score']) for text, label in TEST_EXAMPLES]
    evaluated = [(label, score) for label, score in results if score is not None]
    labels = [label for label, _ in evaluated]
    scores = [score for _, score in evaluated]
    predictions = [int(score >= THRESHOLD) for score in scores]
    matrix = confusion_matrix(labels, predictions, labels=[0, 1]).tolist()
    correlation = (float(np.corrcoef(labels, scores)[0, 1])
                   if len(scores) > 1 and np.std(scores) > 0 and np.std(labels) > 0 else None)
    return jsonify(accuracy=float(accuracy_score(labels, predictions)) if evaluated else None,
                   correct=sum(a == b for a, b in zip(labels, predictions)),
                   evaluated=len(evaluated), total=len(results),
                   unscored=len(results) - len(evaluated), confusion_matrix=matrix,
                   pearson_label_score=correlation, classification_threshold=THRESHOLD,
                   dataset='synthetic_holdout',
                   limitation='Mały, syntetyczny zbiór testowy: wynik jest tylko demonstracją.')


@app.get('/health')
def health():
    return jsonify(status='ok')


@app.post('/analyze')
def analyze_route():
    data = request.get_json(silent=True)
    if not isinstance(data, dict) or not isinstance(data.get('text'), str):
        return jsonify(error='Pole text musi być tekstem.'), 422
    text = data['text'].strip()
    if not text or len(text) > 2000:
        return jsonify(error='Tekst musi mieć od 1 do 2000 znaków.'), 422
    return jsonify(analyze(text))


if __name__ == '__main__':
    app.run(host='0.0.0.0', port=5005, debug=False)
