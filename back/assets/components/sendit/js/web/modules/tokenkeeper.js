/**
 * Свежесть токена SendIt (sitoken) во вкладке.
 * Срок токена — из куки SendIt: sitokenexp (истечение) и sitime (момент выдачи) по часам сервера.
 * Новый токен выдаёт экшен token в action.php и сам кладёт его в куку SendIt.
 */
export class TokenKeeper {
  constructor(hub, actionUrl, margin = 60) {
    this.hub = hub;
    this.actionUrl = actionUrl;
    this.margin = margin * 1000;
    this.pending = null;
    this.syncClock();

    // Вкладка висела в фоне или ноутбук спал — обновить заранее, до заполнения формы
    document.addEventListener('visibilitychange', () => {
      document.visibilityState === 'visible' && this.ensureFresh();
    });
    window.addEventListener('pageshow', (e) => {
      e.persisted && this.ensureFresh();
    });
  }

  /** Расхождение часов сервера и клиента, мс. Кука выдана только что — со страницей или экшеном token. */
  syncClock() {
    const serverTime = Number(this.hub.getComponentCookie('sitime') || 0);
    this.skew = serverTime ? serverTime * 1000 - Date.now() : 0;
  }

  getToken() {
    return this.hub.getComponentCookie('sitoken') || '';
  }

  /** Токену осталось жить меньше запаса. Без sitokenexp (кука старого формата) — не знаем, не трогаем. */
  isStale() {
    const expires = Number(this.hub.getComponentCookie('sitokenexp') || 0) * 1000;
    return expires > 0 && expires - (Date.now() + this.skew) < this.margin;
  }

  /** Новый токен с сервера; параллельные вызовы ждут один запрос. */
  refresh() {
    if (!this.pending) {
      this.pending = fetch(this.actionUrl, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {'X-SIACTION': 'token'}
      })
        .then(response => response.json())
        .then(result => {
          if (!result.success || !result.data?.sitoken) {
            throw new Error(result.message || 'SendIt token refresh failed');
          }
          this.syncClock();
          return this.getToken() || result.data.sitoken;
        })
        .finally(() => {
          this.pending = null;
        });
    }
    return this.pending;
  }

  async ensureFresh() {
    if (!this.isStale()) {
      return;
    }
    try {
      await this.refresh();
    } catch (e) {
      console.error('SendIt token refresh error:', e);
    }
  }
}
