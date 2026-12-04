# Peta Fitur & Arsitektur: web sewa tenda camping bwi

## Diagram Alur Arsitektur (Mermaid)

```mermaid
flowchart TD
  %% Nodes
  frontend["Frontend Vue (Next.js)"]:::module
  backend["Backend Laravel API"]:::module
  booking["Modul Pemesanan"]:::module
  inventory["Manajemen Stok Tenda"]:::module
  payment["Payment Gateway"]:::integration
  users["users"]:::entity
  tents["tents"]:::entity

  %% Edges / Relations
  frontend -->|mengirim request ke| backend
  backend -->|memproses| booking
  backend -->|kelola| inventory
  booking -->|integrasi dengan| payment
  inventory -->|menyimpan data di| tents
  backend -->|otentikasi terhadap| users

  %% Visual Styling
  classDef module fill:#3b82f6,stroke:#1d4ed8,color:#ffffff,stroke-width:2px;
  classDef entity fill:#6366f1,stroke:#4338ca,color:#ffffff,stroke-width:2px;
  classDef integration fill:#f59e0b,stroke:#d97706,color:#ffffff,stroke-width:2px;
```

## Daftar Modul & Entitas
- **Frontend Vue (Next.js)** (Modul)
- **Backend Laravel API** (Modul)
- **Modul Pemesanan** (Modul)
- **Manajemen Stok Tenda** (Modul)
- **Payment Gateway** (Integrasi Eksternal)
- **users** (Basis Data / Entitas)
- **tents** (Basis Data / Entitas)
