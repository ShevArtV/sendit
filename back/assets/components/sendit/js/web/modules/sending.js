import {Base} from './base.js';
import {TokenKeeper} from './tokenkeeper.js';

export class Sending extends Base {
  initialize() {
    this.events = {
      before: 'si:send:before',
      reset: 'si:send:reset',
      resetAfter: 'si:send:reset:after',
      after: 'si:send:after',
      success: 'si:send:success',
      error: 'si:send:error',
      finish: 'si:send:finish',
    };
    this.tokenKeeper = new TokenKeeper(this.hub, this.config.actionUrl, this.config.tokenRefreshMargin ?? 60);
    // Формы, отправленные сабмитом, — повтор после отказа по токену идёт через requestSubmit (капча решится заново)
    this.submitRoots = new WeakSet();
    // Цели, уже повторённые после отказа по токену, — против цикла
    this.tokenRetried = new WeakSet();

    document.addEventListener('submit', (e) => {
      const submitter = e.target.closest(this.config.eventSelector.replace('="${eventName}"', ''));
      const root = submitter ? this.getRoot(submitter) : this.getRoot(e.target);

      if (root) {
        e.preventDefault();
        if (submitter && submitter.dataset[this.config.eventKey] !== e.type) {
          return false;
        }
        this.submitRoots.add(root);
        this.sendRequest(root, root.dataset[this.config.presetKey]);
      }
    });
    document.addEventListener('change', this.sendField.bind(this));
    document.addEventListener('input', this.sendField.bind(this));
    document.addEventListener('click', (e) => {
      if(typeof e.target.closest !== 'function'){
        return;
      }
      const submitter = e.target.closest(this.config.eventSelector.replace('${eventName}', e.type));
      if (submitter) {
        const root = this.getRoot(submitter);
        if (root) {
          if (submitter.type === 'reset') {
            this.resetForm(root);
            this.resetAllErrors(root);
          }
          this.sendField(e);
        }
      }
    });
  }

  getRoot(target) {
    return target.form && target.form.closest(this.config.rootSelector)
      ? target.form.closest(this.config.rootSelector) : target.closest(this.config.rootSelector);
  }

  sendField(e) {
    const field = this.submitter = e.target.closest(this.config.presetSelector);
    const root = field ? this.getRoot(field) : this.getRoot(e.target);
    if (!field && !root) return;
    const preset = (field && field.dataset[this.config.presetKey]) ? field.dataset[this.config.presetKey] : root.dataset[this.config.presetKey];
    if (root) {
      this.resetError(e.target.name, root);
    }
    if (field && field.tagName !== 'FORM') {
      if (field.dataset[this.config.eventKey] === e.type) {
        field.tagName !== 'BUTTON' ? this.sendRequest(field, preset) : this.sendRequest(root, preset);
      }
    } else {
      if (root && root.dataset[this.config.eventKey] === e.type) {
        this.sendRequest(root, preset);
      }
    }
  }

  /**
   * @deprecated
   */
  prepareSendParams(root, preset = '', params = new FormData(), action = 'send') {
    return this.sendRequest(root, preset, params, action);
  }

  /**
   * @deprecated
   */
  async send(target, url, headers, params, method = 'POST') {
    return this.fetch(target, url, headers, params, method);
  }

  sendRequest(root, preset = '', params = new FormData(), action = 'send') {
    if(!preset){
      return;
    }
    if (root !== document) {
      if (root.tagName === 'FORM') {
        params = !params.keys().next().done ? params : new FormData(root);
      } else if (root.name) {
        params.append(root.name, root.value);
      } else {
        const fields = root.querySelectorAll('input, select, textarea, button');
        if (fields.length) {
          fields.forEach(field => field.name && params.append(field.name, field.value));
        }
      }
    }

    const headers = {
      'X-SIFORM': (root !== document && root.dataset[this.config.rootKey]) ? root.dataset[this.config.rootKey] : '',
      'X-SIACTION': action,
      'X-SIPRESET': preset,
      'X-SITOKEN': this.hub.getComponentCookie('sitoken') || ''
    };
    return this.fetch(root, this.config.actionUrl, headers, params);
  }

  async fetch(target, url, headers, params, method = 'POST') {
    const viaSubmit = this.submitRoots.delete(target);
    const replayParams = new FormData();
    params.forEach((value, key) => replayParams.append(key, value));
    if ('X-SITOKEN' in headers) {
      await this.tokenKeeper.ensureFresh();
      headers['X-SITOKEN'] = this.tokenKeeper.getToken();
    }

    const preset = headers['X-SIPRESET'] || '';
    const protection = window.siProtection?.[preset] || window.siConfig?.protectionMap?.[preset] || {};

    if (protection.sign) {
      try {
        const signature = await this.hub.BehaviorSign.createSignature();
        params.append('_behavior_signature', signature);
      } catch (e) {
        console.error('BehaviorSign error:', e);
      }
    } else {
      if(!params.has('isBot')){
        const userBehaviorAnalysisResult = this.hub?.SessionLogger?.requestAnalysis();
        params.append('isBot', '0');
        if(userBehaviorAnalysisResult){
          params.set('isBot', userBehaviorAnalysisResult.isBot ? '1' : '0');
        }
      }
    }

    if (protection.pow) {
      try {
        const nonce = await this.hub.ProofOfWork.solve(protection.powDifficulty || 18);
        params.append('_pow_nonce', nonce);
      } catch (e) {
        console.error('ProofOfWork error:', e);
      }
    }

    url = url || this.config.actionUrl;
    this.fetchOptions = {
      method: method,
      body: params,
      headers: headers
    };
    if (!this.hub.dispatchEvent(this.events.before, {
      bubbles: true,
      cancelable: true,
      detail: {
        action: headers['X-SIACTION'],
        target: target,
        fetchOptions: this.fetchOptions,
        headers: headers,
        Sending: this
      }
    })) {
      this.finish(target, headers, this.aborted('cancelled'));
      return;
    }

    if(!protection.sign && Number(this.fetchOptions.body.get('isBot')) === 1){
      this.hub.Notify?.info(this.hub.getComponentCookie('simsgantispam'));
      this.finish(target, headers, this.aborted('antibot'));
      return;
    }

    this.resetAllErrors(target);

    let result;
    try {
      const response = await fetch(url, this.fetchOptions);
      result = await response.json();
    } catch (e) {
      console.error('SendIt request error:', e);
      this.finish(target, headers, this.aborted('network'));
      return;
    }
    // Ответ без data (например [] на неизвестный экшен) не должен ронять обработку ниже
    if (!result || typeof result !== 'object' || Array.isArray(result)) {
      result = {success: false, message: '', data: {}};
    }
    result.data = result.data || {};
    this.result = result;

    if (this.result.data?._newPowChallenge) {
      this.hub.ProofOfWork && (this.hub.ProofOfWork.challenge = this.result.data._newPowChallenge);
      this.hub.setComponentCookie('sipowchallenge', this.result.data._newPowChallenge);
    }
    if (this.result.data?._newBehaviorKey) {
      if (this.hub.BehaviorSign) {
        this.hub.BehaviorSign.keyHex = this.result.data._newBehaviorKey;
        this.hub.BehaviorSign.encryptionKey = null;
      }
      this.hub.setComponentCookie('sibehaviorkey', this.result.data._newBehaviorKey);
    }

    if (!this.hub.dispatchEvent(this.events.after, {
      bubbles: true,
      cancelable: true,
      detail: {
        action: headers['X-SIACTION'],
        headers: headers,
        target: target,
        result: this.result,
        Sending: this
      }
    })) {
      return this.complete(target, headers, false);
    }

    if (this.needsTokenRetry(target) && await this.refreshForRetry(target)) {
      // Этот цикл закончен, повтор начнёт свой: before у подписчиков парный с finish
      this.finish(target, headers, this.aborted('retry'));
      return viaSubmit && target.tagName === 'FORM'
        ? target.requestSubmit()
        : this.fetch(target, url, headers, replayParams, method);
    }

    if (this.result.success) {
      if (!this.hub.dispatchEvent(this.events.success, {
        bubbles: true,
        cancelable: true,
        detail: {
          action: headers['X-SIACTION'],
          headers: headers,
          target: target,
          result: this.result,
          Sending: this
        }
      })) {
        return this.complete(target, headers, false);
      }

      this.success(this.result, target);
    } else {
      if (!this.hub.dispatchEvent(this.events.error, {
        bubbles: true,
        cancelable: true,
        detail: {
          action: headers['X-SIACTION'],
          headers: headers,
          target: target,
          result: this.result,
          Sending: this
        }
      })) {
        return this.complete(target, headers, false);
      }

      this.error(this.result, target);
    }

    if (this.result.data.resultBlockSelector) {
      const resultBlocks = document.querySelectorAll(this.result.data.resultBlockSelector);
      if (this.result.data.html) {
        if (resultBlocks.length) {
          this.result.data.resultShowMethod === 'insert' && resultBlocks.forEach(block => block.innerHTML = this.result.data.html);
          this.result.data.resultShowMethod === 'append' && resultBlocks.forEach(block => block.insertAdjacentHTML('beforeend', this.result.data.html));
        }
      } else {
        if (resultBlocks.length) {
          this.result.data.resultShowMethod === 'insert' && resultBlocks.forEach(block => block.innerHTML = '');
        }
      }
    }

    return this.complete(target, headers);
  }

  /** Конец цикла с ответом сервера: finish и выдача результата (отменённая подписчиком обработка — без него). */
  complete(target, headers, returnResult = true) {
    const result = this.result;
    delete this.result;
    this.finish(target, headers, result);
    return returnResult ? result : undefined;
  }

  /**
   * si:send:finish — ровно один на каждый si:send:before, чем бы ни кончилась отправка:
   * подписчики снимают по нему блокировку формы и спиннер. detail.aborted — почему запрос
   * не дошёл до обработки ответа: cancelled, antibot, network, retry; пусто — ответ получен.
   */
  finish(target, headers, result) {
    this.hub.dispatchEvent(this.events.finish, {
      bubbles: true,
      cancelable: false,
      detail: {
        action: headers['X-SIACTION'],
        headers: headers,
        target: target,
        result: result,
        aborted: result.data?.aborted || '',
        Sending: this
      }
    });
  }

  aborted(reason) {
    return {success: false, message: '', data: {aborted: reason}};
  }

  success(result, root) {
    const redirectUrl = result.data.redirectUrl;
    const redirectTimeout = Number(result.data.redirectTimeout) || 0;
    const defaultGoals = result.data.goalName?.split(',') || [];
    const layoutGoals = (root.dataset && root.dataset[this.config.goalKey]) ? root.dataset[this.config.goalKey]?.split(',') : [];
    const goals = [...defaultGoals, ...layoutGoals];

    this.hub.Notify?.success(result.message);

    if (result.data.goalName && result.data.counterId && result.data.sendGoal && typeof window.ym !== 'undefined') {
      goals.forEach(goal => ym(result.data.counterId, 'reachGoal', goal));
    }

    if (redirectUrl) {
      setTimeout(() => {
        window.location.href = redirectUrl;
      }, redirectTimeout);
    }


    if (result.data.clearFieldsOnSuccess) {
      this.resetForm(root);
    }
  }

  /**
   * Токен истёк, пока страница была открыта: ошибку не показываем, один раз повторяем отправку.
   * Ошибки полей — обычный ответ, не повторяем. Синхронно: this.result общий для параллельных отправок.
   */
  needsTokenRetry(target) {
    const tokenError = !this.result.success && this.result.data?.tokenError && !this.result.data?.errors;
    if (!tokenError || this.tokenRetried.has(target)) {
      this.tokenRetried.delete(target);
      return false;
    }
    return true;
  }

  /** Новый токен перед повтором; не удалось — false, ответ отдаётся как обычная ошибка. */
  async refreshForRetry(target) {
    const result = this.result;
    try {
      await this.tokenKeeper.refresh();
    } catch (e) {
      console.error('SendIt token refresh error:', e);
      this.result = result;
      return false;
    }
    this.tokenRetried.add(target);
    return true;
  }

  error(result, root) {
    if (!result.data || !result.data.errors) {
      this.hub.Notify?.error(result.message);
    } else {
      if (root.tagName.toLowerCase() !== 'form') {
        root = root.closest(this.config.rootSelector);
      }
      for (let k in result.data.errors) {
        const errorBlock = root.querySelector(this.config.errorBlockSelector.replace('${fieldName}', k));
        const fields = root.querySelectorAll(`[name="${k}"]`);
        if (fields.length) {
          fields.forEach(field => field.classList.add(this.config.errorClass));
        }
        if (errorBlock) {
          errorBlock.textContent = result.data.errors[k];
        } else {
          if (result.data.aliases && result.data.aliases[k]) {
            this.hub.Notify?.error(`${result.data.aliases[k]}: ${result.data.errors[k]}`);
          } else {
            this.hub.Notify?.error(`${result.data.errors[k]}`);
          }
        }
      }
    }
  }

  resetForm(target) {
    if (!this.hub.dispatchEvent(this.events.reset, {
      bubbles: true,
      cancelable: true,
      detail: {
        target: target,
        Sending: this
      }
    })) {
      return;
    }

    if (target.tagName === 'FORM') {
      target.reset();
    } else if (target.value) {
      target.value = '';
    }

    this.hub.dispatchEvent(this.events.resetAfter, {
      bubbles: true,
      cancelable: true,
      detail: {
        target: target,
        Sending: this
      }
    });
  }

  resetAllErrors(target) {
    if (target === document) return;
    const root = this.getRoot(target);
    const errorBlocks = root?.querySelectorAll(this.config.errorBlockSelector.replace('="${fieldName}"', ''));
    const fields = root?.querySelectorAll(`.${this.config.errorClass}`);
    if (fields && fields.length) {
      fields.forEach(field => field.classList.remove(this.config.errorClass));
    }
    if (errorBlocks && errorBlocks.length) {
      errorBlocks.forEach(errorBlock => errorBlock.textContent = '');
    }
  }

  resetError(fieldName, root) {
    const errorBlock = root?.querySelector(this.config.errorBlockSelector.replace('${fieldName}', fieldName));
    const fields = root?.querySelectorAll(`[name="${fieldName}"]`);
    if (fields.length) {
      fields.forEach(field => field.classList.remove(this.config.errorClass));
    }
    if (errorBlock) errorBlock.textContent = '';
  }

}
