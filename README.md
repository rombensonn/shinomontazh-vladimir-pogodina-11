# Шиномонтаж на Погодина, 11

Готовый одностраничный сайт для шиномонтажа во Владимире на основе переданных данных карточки Яндекс.Карт.

## Структура

```text
index.html
assets/
  css/style.css
  js/main.js
  img/industrial-hero.jpg
  img/wheel-balancing.jpg
  img/disc-service.jpg
  img/fasteners-detail.jpg
backend/
  send.php
  config.php
  leads.csv
  .htaccess
robots.txt
sitemap.xml
design-tokens.json
DESIGN.md
```

## Запуск локально

Для статической проверки можно открыть `index.html` в браузере. Для проверки формы нужен PHP-сервер:

```bash
php -S localhost:8080
```

После запуска откройте `http://localhost:8080`.

## Настройка формы

В `backend/config.php` замените:

- `admin_email` — email, куда будут уходить заявки;
- `mail_from` — адрес отправителя на домене сайта;
- `telegram_bot_token` и `telegram_chat_id` — если нужна отправка в Telegram.

Если Telegram не настроен, заявка все равно сохраняется в `backend/leads.csv` и отправляется на email, если email корректно задан.

## Перед публикацией

- Замените `https://example.com/` в `robots.txt` и `sitemap.xml` на реальный домен.
- Проверьте, что хостинг поддерживает PHP 8+ и функцию `mail()` или настроенный SMTP-слой сервера.
- Для Apache уже добавлен `backend/.htaccess`, который закрывает прямой доступ к `config.php` и `leads.csv`.
- Не публикуйте реальные Telegram-токены в frontend: они должны оставаться только в `backend/config.php`.

## Контентные ограничения

Сайт не добавляет неподтвержденные услуги: хранение шин, продажу шин, ремонт боковых порезов, вулканизацию, выездной шиномонтаж, мойку колес, азот, диски на продажу и сход-развал.

## Визуальная система

Редизайн использует тёмный индустриальный стиль, Google Fonts `Manrope`, фотореалистичные тематические изображения и CSS-токены без Tailwind-сборки. Все изображения являются тематическими ассетами, а не фотографиями реального фасада или вывески сервиса.
