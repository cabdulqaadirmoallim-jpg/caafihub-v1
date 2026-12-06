{{-- customer: send a prescription for one medicine (inside shop()) --}}
<div class="scrim" x-show="rxFor" x-cloak x-on:click.self="rxFor = null" x-on:keydown.escape.window="if (!$store.app.ask) { rxFor = null }">
  <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="rx-up-title">
    <template x-if="rxFor">
      <form style="display:contents" x-on:submit.prevent="rxSend()" novalidate>
        <div class="dh">
          <h3 id="rx-up-title" x-text="$store.i.t('rx.send')"></h3><span class="sp"></span>
          <button type="button" class="icon-btn" x-on:click="rxFor = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
        </div>
        <div class="db stack">
          <div class="panel">
            <b x-text="rxFor.name + (rxFor.strength ? ' ' + rxFor.strength : '')"></b>
            <div class="muted small" x-text="rxFor.seller_name"></div>
          </div>
          <p class="muted" x-text="$store.i.t('rx.how')"></p>
          <label class="field">
            <span x-text="$store.i.t('rx.file')"></span>
            <input type="file" accept="application/pdf,image/jpeg,image/png" x-on:change="rxPick($event)" required>
            <small x-text="$store.i.t('rx.file_help')"></small>
          </label>
          <label class="field">
            <span x-text="$store.i.t('orders.qty')"></span>
            <input type="number" inputmode="numeric" x-bind:min="rxFor.min_order_qty || 1" step="1" x-model="rxQty" required>
          </label>
          <p class="alert err" role="alert" x-show="rxErr" x-text="rxErr"></p>
          <p class="muted small" x-text="$store.i.t('rx.privacy')"></p>
        </div>
        <div class="df">
          <button type="submit" class="btn pri block" x-bind:disabled="rxBusy" x-text="rxBusy ? $store.i.t('common.loading') : $store.i.t('rx.send_btn')"></button>
        </div>
      </form>
    </template>
  </aside>
</div>
