# GradPath Client

Frontend React (Vite) untuk GradPath.

## Jalankan lokal

Prasyarat: Node.js.

```bash
npm install
npm run dev
```

Secara default, request `/api` diproxy ke backend Laravel di `http://localhost:8000`.
Ubah target dengan variabel lingkungan `VITE_API_TARGET` bila perlu.

Build produksi:

```bash
npm run build
```
