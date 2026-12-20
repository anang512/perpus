<?php
$pageTitle = $pageTitle ?? 'PerpusKU | Data Kunjungan Perpustakaan';
?>
<!doctype html>
<html lang="id">
  <head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes" />
    <script>
      (() => {
        'use strict';
        const root = document.documentElement;
        if (root.getAttribute('data-lte-color-mode') === 'off') return;
        let stored = null;
        try { stored = localStorage.getItem('lte-theme'); } catch {}
        let resolved = (stored === 'dark' || stored === 'light')
          ? stored
          : (globalThis.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        root.setAttribute('data-bs-theme', resolved);
        root.style.colorScheme = resolved;
      })();
    </script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.3.1/index.css" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.17.1/styles/overlayscrollbars.min.css" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css" crossorigin="anonymous" />
    <link rel="stylesheet" href="/assets/css/adminlte.css" />
    <style>
      .brand-icon-box {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
        background: #0d6efd;
        color: #fff;
      }
      .small-box .small-box-icon {
        position: absolute;
        top: 15px;
        right: 15px;
        font-size: 3.6rem;
        opacity: 0.2;
      }
      .app-sidebar .nav-link.active {
        background-color: #0d6efd;
        color: #ffffff;
      }

      /* Transisi halus saat ganti Light / Dark mode */
body,
.app-header,
.app-main,
.app-footer,
.card,
.table,
.list-group-item,
.form-control,
.form-select {
  transition: background-color 0.35s ease, color 0.35s ease, border-color 0.35s ease, box-shadow 0.35s ease;
}

/* Pastikan sidebar selalu dark mode di kedua tema
.app-sidebar {
  background-color: #212529 !important;
  color: #dee2e6 !important;
} */

  .app-sidebar
  body,
.app-header,
.app-sidebar,
.app-main,
.app-footer,
.card,
.table,
.list-group-item,
.form-control,
.form-select {
  transition: background-color 0.35s ease, color 0.35s ease, border-color 0.35s ease, box-shadow 0.35s ease;
}

/* Desain & Animasi Toggle Switch Tema */
.theme-switch {
  background: transparent;
  border: 0;
  padding: 0;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
}

.theme-switch-track {
  position: relative;
  width: 58px;
  height: 30px;
  border-radius: 999px;
  background: linear-gradient(135deg, #dbeafe, #fde68a);
  border: 1px solid rgba(0, 0, 0, 0.12);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 7px;
  transition: background 0.4s ease, border-color 0.4s ease, box-shadow 0.3s ease;
}

.theme-switch:hover .theme-switch-track {
  box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.2);
}

.theme-switch-track .icon-sun {
  font-size: 0.72rem;
  color: #d97706;
  opacity: 0.9;
}



.theme-switch-track .icon-moon {
  font-size: 0.72rem;
  color: #64748b;
  opacity: 0.65;
}

.theme-switch-thumb {
  position: absolute;
  top: 2px;
  left: 2px;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: #ffffff;
  color: #f59e0b;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.78rem;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.22);
  transition: transform 0.42s cubic-bezier(0.34, 1.56, 0.64, 1), background-color 0.35s ease, color 0.35s ease;
}

.theme-switch-thumb .thumb-icon {
  transition: transform 0.45s cubic-bezier(0.34, 1.56, 0.64, 1);
}

/* Tampilan saat Dark Mode aktif */
[data-bs-theme="dark"] .theme-switch-track {
  background: linear-gradient(135deg, #0f172a, #1e293b);
  border-color: rgba(255, 255, 255, 0.16);
}

[data-bs-theme="dark"] .theme-switch-track .icon-sun {
  color: #94a3b8;
  opacity: 0.45;
}

[data-bs-theme="dark"] .theme-switch-track .icon-moon {
  color: #93c5fd;
  opacity: 0.95;
}

[data-bs-theme="dark"] .theme-switch-thumb {
  transform: translateX(28px);
  background: #0d6efd;
  color: #ffffff;
  box-shadow: 0 2px 10px rgba(13, 110, 253, 0.55);
}

[data-bs-theme="dark"] .theme-switch-thumb .thumb-icon {
  transform: rotate(360deg);
}
      @media print {
        .no-print, .app-header, .app-sidebar, .app-footer { display: none !important; }
        .app-main { margin: 0 !important; padding: 0 !important; }
        .card { box-shadow: none !important; border: 1px solid #dee2e6 !important; }
      }


      
/* 1. Transisi buka-tutup sidebar yang halus (spring ease-out) */
  .app-sidebar,
  .app-header,
  .app-main,
  .app-footer {
    transition:
      margin-left 0.38s cubic-bezier(0.22, 1, 0.36, 1),
      transform 0.38s cubic-bezier(0.22, 1, 0.36, 1),
      width 0.38s cubic-bezier(0.22, 1, 0.36, 1),
      box-shadow 0.3s ease !important;
  }

  /* 2. Efek kedalaman & slide saat sidebar ditutup/dibuka */
  .app-sidebar {
    will-change: transform, margin-left;
  }
  body.sidebar-collapse .app-sidebar {
    opacity: 0.92;
  }
  body:not(.sidebar-collapse) .app-sidebar {
    box-shadow: 4px 0 24px rgba(0, 0, 0, 0.12) !important;
  }

  /* 3. Animasi teks & ikon menu meluncur masuk bertahap (stagger) */
  @keyframes perpusNavFadeIn {
    from {
      opacity: 0;
      transform: translateX(-10px);
    }
    to {
      opacity: 1;
      transform: translateX(0);
    }
  }

  body:not(.sidebar-collapse) .sidebar-menu .nav-item {
    animation: perpusNavFadeIn 0.35s cubic-bezier(0.22, 1, 0.36, 1) both;
  }
  body:not(.sidebar-collapse) .sidebar-menu .nav-item:nth-child(2)  { animation-delay: 0.03s; }
  body:not(.sidebar-collapse) .sidebar-menu .nav-item:nth-child(3)  { animation-delay: 0.06s; }
  body:not(.sidebar-collapse) .sidebar-menu .nav-item:nth-child(4)  { animation-delay: 0.09s; }
  body:not(.sidebar-collapse) .sidebar-menu .nav-item:nth-child(5)  { animation-delay: 0.12s; }
  body:not(.sidebar-collapse) .sidebar-menu .nav-item:nth-child(6)  { animation-delay: 0.15s; }
  body:not(.sidebar-collapse) .sidebar-menu .nav-item:nth-child(7)  { animation-delay: 0.18s; }
  body:not(.sidebar-collapse) .sidebar-menu .nav-item:nth-child(8)  { animation-delay: 0.21s; }
  body:not(.sidebar-collapse) .sidebar-menu .nav-item:nth-child(n+9){ animation-delay: 0.24s; }

  /* 4. Efek hover lembut pada setiap item menu & logo */
  .sidebar-menu .nav-link {
    transition: transform 0.2s ease, background-color 0.2s ease, color 0.2s ease;
    border-radius: 0.5rem;
    margin: 0 0.35rem;
  }
  .sidebar-menu .nav-link:hover {
    transform: translateX(4px);
  }
  .sidebar-menu .nav-link .nav-icon {
    transition: transform 0.22s cubic-bezier(0.34, 1.56, 0.64, 1);
  }
  .sidebar-menu .nav-link:hover .nav-icon {
    transform: scale(1.16);
  }
  .brand-icon-box {
    transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
  }
  .brand-link:hover .brand-icon-box {
    transform: rotate(-8deg) scale(1.08);
  }

  /* 5. Animasi ikon tombol hamburger di navbar */
  [data-lte-toggle="sidebar"] i {
    display: inline-block;
    transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1);
  }
  body.sidebar-collapse [data-lte-toggle="sidebar"] i {
    transform: rotate(180deg);
  }
  [data-lte-toggle="sidebar"]:active i {
    transform: scale(0.85);
  }

  /* 6. Efek blur lembut pada overlay saat dibuka di layar HP */
  .sidebar-overlay {
    backdrop-filter: blur(3px);
    -webkit-backdrop-filter: blur(3px);
    transition: opacity 0.3s ease !important;
  }
    </style>
  </head>
