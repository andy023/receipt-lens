# CLAUDE.md — ReceiptLens

ReceiptLens è un'applicazione standalone che sostituisce AWS Textract AnalyzeExpense per l'estrazione
di dati strutturati da ricevute e scontrini, usando un modello vision locale tramite Ollama.

## PROGETTO
- Root: /var/www/html/receiptLens (la root del repo è questa directory: non creare sottocartelle con il nome del progetto)
- Repository: git@github.com:andy023/receipt-lens.git, branch `main`

## STACK
- Backend: PHP 8.3, Slim 4, Composer, PSR-4 (namespace `ReceiptLens\`), `declare(strict_types=1);` in ogni file PHP
- Frontend: React 18 + Vite + TypeScript + Bootstrap 5 (react-bootstrap), in `/frontend`
- Database: SQLite via PDO, in `/storage/receiptlens.sqlite`
- LLM: Ollama su HTTP (default `http://localhost:11434`), modello configurabile, default `qwen3-vl:8b`
- Configurazione tramite `.env` (vlucas/phpdotenv), con `.env.example` versionato

## ARCHITETTURA
- `/backend/src/Ollama`: client HTTP verso Ollama (Guzzle)
- `/backend/src/Extraction`: preprocessing immagini, prompt, schema JSON, mapping verso DTO
- `/backend/src/Validation`: validatori deterministici (P.IVA, totali, date, importi)
- `/backend/src/Domain`: DTO immutabili (`ReceiptData`, `VatLine`, `LineItem`, `ValidationResult`)
- `/backend/src/Http`: controller e middleware Slim
- `/backend/src/Storage`: repository SQLite
- `/backend/bin`: comandi CLI
- Interfaccia `ReceiptExtractor` con metodo `extract(string $filePath): ReceiptData`, così in futuro si potrà
  aggiungere un `TextractExtractor` per i confronti

## REGOLE
- Il modello non deve MAI inventare: un campo non leggibile deve essere `null`
- Gli importi vanno gestiti come stringhe decimali o centesimi interi, mai `float`
- Formati numerici italiani (`1.234,56`) e internazionali (`1,234.56`) vanno entrambi supportati
- Test con PHPUnit per validatori e mapping
- Nessuna dipendenza da servizi cloud esterni
- I dataset di ricevute reali per test e benchmark stanno FUORI dal repository (es. `/var/www/receiptlens-data`)
  e vanno passati ai comandi CLI come argomento

## GIT
- `.gitignore` deve escludere: `.env`, `/backend/vendor`, `/frontend/node_modules`, `/frontend/dist`,
  `/storage/uploads/*`, `/storage/*.sqlite`, `/storage/logs/*`, `/storage/benchmarks/*`
  (mantenendo le cartelle con file `.gitkeep`)
- Mai committare ricevute reali, file `.env` o dati estratti
- Alla fine di ogni fase: eseguire i test, poi un commit con messaggio in formato Conventional Commits
  (es. `feat(extraction): client Ollama e schema JSON`) e `git push origin main`
- Prima di ogni push mostrare il riepilogo dei file modificati

## COMANDI UTILI
- Backend: `cd backend && composer install`, test: `composer test` (PHPUnit)
- Estrazione da CLI: `backend/bin/extract [--raw] <file>` (JSON su stdout, warning/tempi/risposta grezza su stderr)
- Prompt di sistema: `backend/resources/prompts/extraction.md` (modificabile senza toccare il codice)
- Server di sviluppo backend: `cd backend && composer serve` (php -S su `public/`)
- Frontend: `cd frontend && npm install && npm run dev` (richiede Node >= 18; in questa macchina via nvm)
