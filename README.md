# ReceiptLens

Estrazione di dati strutturati da ricevute e scontrini con un modello vision locale (Ollama),
come alternativa self-hosted ad AWS Textract AnalyzeExpense.

> Stato: pipeline di estrazione disponibile da CLI; API HTTP e interfaccia web non ancora implementate.

## Requisiti
- PHP 8.3 con estensioni `pdo_sqlite`, `gd`, `fileinfo`, `curl`, `mbstring` (consigliate `imagick` ed `exif`)
- `pdftoppm` (poppler-utils) per i PDF
- Composer 2
- Node.js >= 18
- [Ollama](https://ollama.com) con un modello vision (default `qwen3-vl:8b`): `ollama pull qwen3-vl:8b`

## Setup
```bash
cp .env.example .env

# Backend
cd backend
composer install
composer test
composer serve        # http://localhost:8080

# Frontend
cd ../frontend
npm install
npm run dev           # http://localhost:5173
```

## Estrazione da riga di comando
```bash
backend/bin/extract /var/www/receiptlens-data/scontrino.jpg        # JSON su stdout
backend/bin/extract --raw /var/www/receiptlens-data/fattura.pdf    # + risposta grezza del modello
```
Formati supportati: JPEG, PNG, WebP, GIF, TIFF, HEIC (con Imagick) e PDF (prima pagina).
Il prompt di sistema è in `backend/resources/prompts/extraction.md`.

Il modello vision richiede molta memoria: con `qwen3-vl:8b` su CPU servono più di 8 GB di RAM liberi.

## Struttura
```
backend/   API Slim 4, logica di estrazione e validazione, comandi CLI (bin/)
frontend/  React 18 + Vite + TypeScript + react-bootstrap
storage/   database SQLite, upload, log, benchmark (non versionati)
```

I dataset di ricevute reali non fanno parte del repository: tenerli fuori (es. `/var/www/receiptlens-data`)
e passarli ai comandi CLI come argomento.
