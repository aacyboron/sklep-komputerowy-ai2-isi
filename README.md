# Sklep komputerowy

- `frontend/` — aplikacja React SPA, jej style i konfiguracja Vite.
- `backend/` — API Laravel, modele, migracje, testy i konfiguracja serwera.
- `moderacja/` — usługa Flask analizująca toksyczność komentarzy.
- `nginx/` i `php-fpm/` — konfiguracja uruchomienia aplikacji w Dockerze.

Frontend wymienia dane z backendem przez API JSON. SFWP produktów jest wykonywane przez backend, a SFWP kategorii przez frontend po pobraniu pełnej listy. Koszyk i zamawianie wymagają logowania.

Uruchom Docker Desktop, a następnie w katalogu projektu wykonaj `start-docker.bat --build`. Skrypt przygotuje brakującą konfigurację środowiska i uruchomi usługi. Przy kolejnym uruchomieniu bez zmian w obrazach można użyć `start-docker.bat`.

Do pracy nad frontendem użyj `npm install` i `npm run dev` w katalogu `frontend/`. Vite kieruje żądania API na lokalny backend pod adresem `http://localhost:8000`.

Reset hasła wymaga skonfigurowania poczty w `backend/.env`: ustaw `APP_URL` na adres aplikacji oraz `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` i `MAIL_FROM_ADDRESS` zgodnie z usługą pocztową. Domyślne `MAIL_MAILER=log` zapisuje wiadomości w logu Laravel i nie wysyła ich do skrzynki. Po zmianie konfiguracji uruchom ponownie kontenery.

Przykładowe opinie do sprawdzania moderacji dodaje `ModerationDemoSeeder`. Po uruchomieniu backendu system analizuje w tle opinie bez wyniku, dzięki czemu nie opóźnia uruchomienia sklepu. Jeśli usługa moderacji była wtedy niedostępna, można ponowić analizę poleceniem `docker compose exec php-fpm php artisan reviews:analyze-existing --missing`. Bez `--missing` polecenie ponownie sprawdza wszystkie niepuste komentarze. Polecenie zapisuje wyniki, nie zmienia wcześniejszych statusów ani decyzji administratora i nie nalicza kar. Komentarze demonstracyjne tworzone są na odrębnym koncie testowym.
