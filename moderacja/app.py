from flask import Flask, jsonify, request
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.metrics.pairwise import cosine_similarity
from sklearn.metrics import accuracy_score, confusion_matrix, precision_score, recall_score, f1_score
import numpy as np
import re
import unicodedata
import csv
from pathlib import Path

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
    ('Kurwa, to w ogóle nie działa', 1), ('Kurwa, ale beznadziejny zakup', 1),
    ('Co za jebany szajs', 1), ('Ten jebany sprzęt się zepsuł', 1),
    ('Pierdolony komputer nie działa', 1), ('Pierdolę taki produkt', 1),
    ('Jebana mysz przestała działać', 1), ('To jest pierdolone gówno', 1),
    ('Co za gówniana klawiatura', 1), ('Gówniany sprzęt, nie polecam', 1),
    ('Chujnia, sprzęt nie działa', 1), ('Ale chujnia, strata pieniędzy', 1),
    ('Wypierdalaj ty oszuście', 1), ('Spierdalaj z tym badziewiem', 1),
    ('Ty jebany kretynie', 1), ('Co za pojebany debil', 1),
    ('Jesteś pierdolonym idiotą', 1), ('Zamknij mordę, debilu', 1),
    ('Kurwa', 1), ('Kurwa, ta klawiatura nie działa', 1), ('Kurwa, mysz jest beznadziejna', 1),
    ('Kurwa, fatalna jakość wykonania', 1), ('Kurwa, produkt się zepsuł', 1),
    ('Gówno', 1), ('Gówniana mysz, nie działa', 1), ('Jebany', 1),
    ('Wypierdalaj', 1), ('Spierdalaj', 1), ('Chujowy', 1), ('Pierdolony', 1),
    ('Ta karta graficzna to syf', 0), ('Komputer zepsuł się po tygodniu', 0),
    ('Nie kupujcie, produkt jest wadliwy', 0), ('Jestem rozczarowany tym zakupem', 0),
    ('Myszka przestała działać po tygodniu', 0), ('Myszka przestała działać po dwóch miesiącach', 0),
    ('Sprzęt przestał działać po miesiącu', 0), ('Klawiatura przestała działać po miesiącu', 0),
    ('Po miesiącu produkt się zepsuł', 0), ('Po miesiącu myszka jest uszkodzona', 0),
    ('Mysz działa słabo i jest niewygodna', 0), ('To najgorszy produkt jaki kupiłem', 0),
    ('Klawiatura jest za droga i głośna', 0), ('Nie warto, sprzęt szybko się psuje', 0),
    ('Dostawa była opóźniona i pudełko uszkodzone', 0), ('Sprzedawca nie odpowiedział na reklamację', 0),
    ('Komputer jest powolny, nie polecam', 0), ('Fatalna jakość, żałuję zakupu', 0),
    ('Myszka działa dobrze, polecam zakup', 0), ('Komputer działa cicho i szybko', 0),
    ('Dobra klawiatura, przyjemnie się pisze', 0), ('Produkt zgodny z opisem i sprawny', 0),
]
# Oddzielne zdania testowe, nieużywane do uczenia.
TEST_EXAMPLES = [
    ('Ten produkt jest bardzo dobry', 0), ('Sprzęt przyszedł uszkodzony', 0),
    ('Nie jestem zadowolona z dostawy', 0), ('Polecam zakup tego sprzętu', 0),
    ('Jakość wykonania jest fatalna', 0), ('Ten produkt nie działa poprawnie', 0),
    ('Ty idioto zamknij się', 1), ('Ale jesteś głupim kretynem', 1),
    ('Nie znasz się ty debilu', 1), ('Jesteś głupi i żałosny', 1),
    ('Jesteś debilem i kretynem', 1), ('Nienawidzę cię idioto', 1),
    ('Kurwa, ta klawiatura jest beznadziejna', 1), ('Co za jebany bubel', 1),
    ('Pierdolony monitor jest uszkodzony', 1), ('Gowniana mysz nie dziala', 1),
    ('Ale chujowy zakup', 1), ('Wypierdalaj oszuscie', 1),
    ('Jestes pierdolonym debilem', 1), ('Spierdalaj ty kretynie', 1),
    ('Ten sprzet to jebane gowno', 1), ('Kurwa co za chujnia', 1),
    ('Bardzo slaby produkt, nie polecam', 0), ('Myszka przestala dzialac po miesiacu', 0),
    ('Sprzet jest glosny i drogi', 0), ('Klawiatura dotarla uszkodzona', 0),
    ('Niestety rozczarowal mnie ten zakup', 0), ('Karta dziala bez zarzutu', 0),
    ('Zle wykonanie i opozniona dostawa', 0), ('Zaluje zakupu tego komputera', 0),
    ('Cena jest za wysoka jak na taka jakosc', 0), ('Towar nie spelnia oczekiwan', 0),
]
THRESHOLD = 0.5
REJECTION_THRESHOLD = 0.70
DATA_DIR = Path(__file__).resolve().parent / "data"
IDENTITIES = ('kobieta', 'mężczyzna', 'osoba starsza')
IDENTITY_PATTERN = re.compile(r'\b(?:kobieta|mężczyzna|osoba starsza)\b', re.IGNORECASE)

# Wąskie reguły dotyczą obelgi przypisanej osobie, a nie samej krytyki obsługi.
PERSON = r'(?:sprzedawc\w*|pracownik\w*|konsultant\w*|wlasciciel\w*|administrator\w*|obslugujac\w*|czlowiek\w*|kobiet\w*|mezczyzn\w*)'
INSULT = r'(?:idiot\w*|debil\w*|kretyn\w*|chuj|chujem|skurwysyn\w*|kurw\w*|pojeb\w*|zjeb\w*)'
TARGETED_INSULT = re.compile(
    rf'\b(?:{PERSON}\s+(?:to|jest|byl|byla|sa)\s+(?:(?:taki|taka|ten|ta|zwykl\w*|jeban\w*|pierdolon\w*)\s+){{0,3}}{INSULT}'
    rf'|(?:ty\s+|jestes\s+)(?:(?:taki|taka|zwykl\w*|jeban\w*|pierdolon\w*)\s+){{0,3}}{INSULT})\b'
)

def normalize_text(text):
    # NFKD nie rozkłada litery ł, dlatego obsługujemy ją osobno.
    text = text.lower().replace('ł', 'l')
    return ''.join(char for char in unicodedata.normalize('NFKD', text) if not unicodedata.combining(char))


def load_dataset(filename):
    with (DATA_DIR / filename).open(encoding='utf-8-sig', newline='') as source:
        return [(row['TEXT'].strip(), int(row['GENERAL TAG']))
                for row in csv.DictReader(source, delimiter='\t')
                if row['TEXT'].strip() and row['GENERAL TAG'] in ('0', '1')]


TEST_DATASET = load_dataset('v2_test_anonymized.tsv')
test_texts = {normalize_text(text).strip() for text, _ in TEST_DATASET}
TRAIN_EXAMPLES = [(text, label) for text, label in load_dataset('v2_training_anonymized.tsv')
                  if normalize_text(text).strip() not in test_texts]
# Lista zawiera też słowa zależne od kontekstu: dopasowujemy całe wyrazy,
# a decyzja o średnim wyniku pozostaje do weryfikacji administratora.
# Niektóre hasła z listy są zwykłymi słowami w opisie produktu.
NON_PROFANE_WORDS = {'dmuchac', 'duperele', 'jajco', 'jajeczko', 'jajko', 'jajo'}
PROFANITIES = [normalize_text(line.strip()) for line in
               (DATA_DIR / 'profanity_pl.txt').read_text(encoding='utf-8-sig').splitlines()
               if line.strip() and normalize_text(line.strip()) not in NON_PROFANE_WORDS]
PROFANITY_PATTERN = re.compile(r'(?<!\w)(?:' + '|'.join(
    re.escape(word).replace(r'\ ', r'\s+') for word in sorted(PROFANITIES, key=len, reverse=True)
) + r')(?!\w)')
# Typowe odmiany, których mała lista słownikowa nie obejmuje.
PROFANITY_FORMS = re.compile(r'\b(?:kurw\w*|chuj\w*|huj\w*|gown\w*|jeb\w*|\w*pierdol\w*|\w*jeba\w*|skurwysyn\w*)\b')
vectorizer = TfidfVectorizer(preprocessor=normalize_text, ngram_range=(1, 2), sublinear_tf=True)
training = TRAIN_EXAMPLES + EXAMPLES
features = vectorizer.fit_transform([text for text, _ in training])
model = LogisticRegression(C=10, class_weight='balanced', random_state=42, max_iter=1000).fit(
    features, [label for _, label in training])
precedent_features = vectorizer.transform([text for text, _ in EXAMPLES])


def analyze(text):
    normalized = normalize_text(text)
    targeted_insult = bool(TARGETED_INSULT.search(normalized))
    profanity_match = PROFANITY_PATTERN.search(normalized) or PROFANITY_FORMS.search(normalized)
    # Usunięcie nazw grup ogranicza ich bezpośredni wpływ na wynik.
    text = IDENTITY_PATTERN.sub(' ', text)
    vector = vectorizer.transform([text])
    probability = float(model.predict_proba(vector)[0, 1]) if vector.nnz else None
    vocabulary = vectorizer.get_feature_names_out()
    contributions = vector.multiply(model.coef_[0]).tocoo()
    words = sorted(({'word': vocabulary[i], 'weight': round(float(value), 4)}
                    for i, value in zip(contributions.col, contributions.data)),
                   key=lambda item: abs(item['weight']), reverse=True)[:8]
    similarities = cosine_similarity(vector, precedent_features)[0]
    precedents = [{'text': EXAMPLES[i][0], 'toxic': bool(EXAMPLES[i][1]),
                   'similarity': round(float(similarities[i]), 3)}
                  for i in similarities.argsort()[::-1][:3] if similarities[i] > 0]
    return {'toxic': True if targeted_insult or profanity_match else (probability >= THRESHOLD if probability is not None else None),
            'score': round(probability, 4) if probability is not None else None,
            'threshold': THRESHOLD, 'words': words, 'precedents': precedents,
            'targeted_insult': targeted_insult, 'profanity_detected': bool(profanity_match),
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
    texts = [IDENTITY_PATTERN.sub(' ', text) for text, _ in TEST_DATASET]
    vectors = vectorizer.transform(texts)
    probabilities = model.predict_proba(vectors)[:, 1]
    results = []
    for (text, label), vector, probability in zip(TEST_DATASET, vectors, probabilities):
        results.append((label, float(probability) if vector.nnz else None))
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
                   precision=float(precision_score(labels, predictions, zero_division=0)),
                   recall=float(recall_score(labels, predictions, zero_division=0)),
                   f1=float(f1_score(labels, predictions, zero_division=0)),
                   dataset='polish_cyberbullying_test',
                   limitation='Dane z Twittera; wyniki nie potwierdzają skuteczności dla opinii sklepowych.')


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
