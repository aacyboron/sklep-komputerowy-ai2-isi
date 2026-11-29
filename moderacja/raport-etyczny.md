# Raport etyczny: moderacja opinii w sklepie

## Cel i zakres

System wspiera administratora w przeglądaniu opinii o sprzęcie komputerowym. Jego celem jest wskazanie treści, które mogą zawierać atak na osobę, przy zachowaniu możliwości zamieszczania krytycznych opinii o produktach. Negatywna ocena produktu sama w sobie nie powinna być powodem usunięcia komentarza. Analiza jest pomocą dla człowieka, a nie ostatecznym rozstrzygnięciem. Administrator może zatwierdzić opinię albo ją usunąć; decyzje są zapisywane z identyfikatorem administratora, opinii i czasem. W kolejce znajdują się wszystkie nowe i zmienione opinie, nie tylko te uznane za toksyczne. Jeśli usługa analizy nie działa, opinia nadal czeka na decyzję człowieka.

## Dane i sposób działania

Prototyp wykorzystuje mały, przygotowany na potrzeby demonstracji zbiór polskich zdań oznaczonych jako toksyczne lub nietoksyczne. Nie jest to reprezentatywny zbiór rzeczywistych wypowiedzi klientów. Przykłady, w tym obraźliwe sformułowania, są widoczne administratorowi jako podobne precedensy. Nie należy traktować ich jako wzoru wypowiedzi. Model TF-IDF i regresja logistyczna są uczone podczas uruchamiania usługi. Wynik liczbowy jest wynikiem modelu, a nie gwarantowanym prawdopodobieństwem rzeczywistej toksyczności. Szczególnie niski poziom pewności dotyczy nowych słów, odmiany przez przypadki, ironii, kontekstu oraz tekstu mieszanego językowo.

System pokazuje kilka słów i wyrażeń o największym wkładzie do wyniku oraz podobne przykłady. Dodatnia wartość wkładu zwiększa skłonność do klasyfikacji jako toksycznej, a ujemna ją zmniejsza. Wyjaśnienie opisuje działanie tego konkretnego modelu, nie dowodzi zamiaru autora. Podobieństwo liczone jest na podstawie tekstu i nie oznacza identycznego znaczenia. Komentarze, w których nie znaleziono słów znanych modelowi, mogą nie mieć podobnych przykładów ani użytecznych wyjaśnień. Administrator powinien przeczytać całość, a nie podejmować decyzji wyłącznie na podstawie liczby.

## Ryzyko błędów i nierównego traktowania

Fałszywy alarm występuje, gdy nieszkodliwa wypowiedź zostaje oznaczona jako toksyczna. Może to ograniczyć możliwość krytykowania produktów i wpłynąć na zaufanie do sklepu. Fałszywie negatywna klasyfikacja może z kolei dopuścić do publikacji obraźliwą treść, jeżeli administrator nie zauważy problemu. Z tych powodów w prototypie każdy komentarz podlega moderacji, a wynik nie jest automatyczną decyzją. Administrator może zatwierdzić także opinię, którą model oznaczył jako potencjalnie toksyczną.

Nazwy grup mogą występować częściej w określonych przykładach i przez to wpływać na decyzję modelu, nawet jeśli nie stanowią ataku. W prototypie zastosowano jednakowe dla wszystkich komentarzy maskowanie kilku jawnie wymienionych nazw grup przed obliczeniem wyniku. Nie wymaga to pytania użytkownika o przynależność do grupy. To ograniczenie jest bardzo proste: nie obejmuje odmiany słów, synonimów ani innych grup i może też usunąć informację potrzebną do oceny kontekstu. Nie stanowi dowodu bezstronności ani uniwersalnej ochrony przed dyskryminacją.

Endpoint pomiarowy podaje odsetek fałszywych alarmów (FPR) dla kilku nazw grup na niewielkim, syntetycznym zestawie neutralnych zdań, z tą samą liczbą przykładów dla każdej grupy. FPR to liczba neutralnych zdań błędnie oznaczonych jako toksyczne podzielona przez liczbę neutralnych zdań w danej grupie. Wynik pozwala zademonstrować sposób obliczenia i porównania, lecz nie pozwala wyciągać wniosków o zachowaniu systemu wobec prawdziwych użytkowników. Przed poważną oceną należałoby stworzyć niezależny, odpowiednio duży i zróżnicowany zbiór testowy z adnotacjami kilku osób, uwzględniający język polski oraz różne formy i konteksty wypowiedzi. Wyniki powinny obejmować liczebność prób i niepewność, a porównanie przed i po zmianie modelu musi być wykonane na tych samych danych.

## Nadzór, prywatność i dalsze postępowanie

Dostęp do kolejki i decyzji powinien mieć jedynie administrator. Komentarz i jego analiza są przekazywane z aplikacji do lokalnej usługi Python. Historia decyzji przechowuje również kopię usuniętej treści, co pomaga wyjaśnić działanie moderatora, ale oznacza dalsze przechowywanie tekstu. W prawdziwym wdrożeniu należałoby określić czas przechowywania, zasady dostępu, sposób realizowania żądań usunięcia danych oraz zabezpieczyć połączenie między usługami. Nie należy umieszczać danych osobowych w przykładach demonstracyjnych ani publikować historii moderacji.

Przed użyciem poza projektem szkolnym potrzebne są rzeczywiste, legalnie zebrane dane, weryfikacja jakości etykiet, niezależna ocena błędów i grup, przegląd językowy oraz procedura odwołania od decyzji administratora. Obecna implementacja jest demonstracją procesu; nie jest produkcyjnym systemem moderacji. Jeżeli model nie działa lub nie potrafi wyjaśnić decyzji, opinia pozostaje w kolejce do oceny człowieka.
