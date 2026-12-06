(function (global) {
  'use strict';

  class GradPathApiError extends Error {
    constructor(status, code, message) {
      super(message);
      this.name = 'GradPathApiError';
      this.status = status;
      this.code = code;
    }
  }

  function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  }

  async function apiFetch(path, options) {
    const opts = options || {};
    const headers = Object.assign(
      {
        Accept: 'application/json',
        'Content-Type': 'application/json',
      },
      opts.headers || {}
    );

    const csrf = getCsrfToken();
    if (csrf) {
      headers['X-CSRF-TOKEN'] = csrf;
    }

    const response = await fetch(path, Object.assign({}, opts, { headers }));
    let payload = {};
    try {
      payload = await response.json();
    } catch (_err) {
      payload = {};
    }

    if (!response.ok) {
      const code = payload && payload.code ? String(payload.code) : 'HTTP_' + response.status;
      const message =
        payload && payload.message
          ? String(payload.message)
          : 'Terjadi kesalahan saat menghubungi server.';
      throw new GradPathApiError(response.status, code, message);
    }

    return payload;
  }

  const VARIANT_CLASSES = {
    error: {
      box: 'bg-red-50 border-red-300 text-red-900',
      badge: 'bg-red-100 text-red-800 border-red-200',
      msg: 'text-red-800',
    },
    warning: {
      box: 'bg-amber-50 border-amber-300 text-amber-900',
      badge: 'bg-amber-100 text-amber-800 border-amber-200',
      msg: 'text-amber-900',
    },
    info: {
      box: 'bg-white border-blue-200 text-slate-900',
      badge: 'bg-blue-50 text-blue-700 border-blue-200',
      msg: 'text-slate-600',
    },
    success: {
      box: 'bg-white border-emerald-200 text-slate-900',
      badge: 'bg-emerald-50 text-emerald-700 border-emerald-200',
      msg: 'text-slate-600',
    },
  };

  function showToast(options) {
    const container = document.getElementById('gradpath-toast-container');
    if (!container) return;

    const type = options.type || 'info';
    const styles = VARIANT_CLASSES[type] || VARIANT_CLASSES.info;
    const el = document.createElement('div');
    el.setAttribute('role', type === 'error' || type === 'warning' ? 'alert' : 'status');
    el.className =
      'pointer-events-auto rounded-[12px] border shadow-lg p-4 flex items-start justify-between gap-3 ' +
      styles.box;

    const content = document.createElement('div');
    content.className = 'flex-1 min-w-0';

    if (options.title || options.code) {
      const header = document.createElement('div');
      header.className = 'flex flex-wrap items-center gap-2 mb-0.5';

      if (options.title) {
        const titleEl = document.createElement('p');
        titleEl.className = 'text-sm font-semibold';
        titleEl.textContent = options.title;
        header.appendChild(titleEl);
      }

      if (options.code) {
        const codeEl = document.createElement('span');
        codeEl.className =
          'px-1.5 py-0.5 rounded-[4px] border text-[11px] font-mono font-semibold tabular-nums ' +
          styles.badge;
        codeEl.textContent = options.code;
        header.appendChild(codeEl);
      }

      content.appendChild(header);
    }

    const msgEl = document.createElement('p');
    msgEl.className = 'text-xs leading-relaxed font-medium ' + styles.msg;
    msgEl.textContent = options.message || '';
    content.appendChild(msgEl);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'text-xs font-semibold opacity-70 hover:opacity-100 px-1';
    closeBtn.setAttribute('aria-label', 'Tutup notifikasi');
    closeBtn.textContent = '×';
    closeBtn.addEventListener('click', function () {
      el.remove();
    });

    el.appendChild(content);
    el.appendChild(closeBtn);
    container.appendChild(el);

    window.setTimeout(function () {
      if (el.parentNode) el.remove();
    }, 5000);
  }

  function showApiErrorToast(err) {
    if (err instanceof GradPathApiError) {
      const variant = err.code === 'SUDAH_DIPUTUSKAN' ? 'warning' : 'error';
      showToast({
        type: variant,
        title: 'Permintaan Ditolak',
        code: err.status + ' ' + err.code,
        message: err.message,
      });
      return;
    }

    showToast({
      type: 'error',
      title: 'Kesalahan Jaringan',
      message: 'Terjadi konflik sementara, silakan coba lagi.',
    });
  }

  global.GradPathApi = {
    ApiError: GradPathApiError,
    fetch: apiFetch,
    login: function (email, password) {
      return apiFetch('/api/auth/login', {
        method: 'POST',
        body: JSON.stringify({ email: email, password: password }),
      });
    },
  };

  global.GradPathToast = {
    show: showToast,
    showApiError: showApiErrorToast,
  };
})(window);
