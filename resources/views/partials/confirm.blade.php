{{-- In-page confirm dialog (see ask() in components.js) --}}
<div x-data="confirmBox()">
  <template x-if="$store.app.ask">
    <div class="scrim mid" x-on:click.self="answer(false)" x-on:keydown.escape.window="answer(false)">
      <div class="panel stack" role="alertdialog" aria-modal="true" aria-labelledby="ask-title" style="width:min(440px,100%);box-shadow:var(--shadow)">
        <h3 id="ask-title" x-text="$store.app.ask.title || $store.i.t('common.sure')"></h3>
        <p class="muted" x-text="$store.app.ask.text"></p>
        <template x-if="$store.app.ask.input">
          <label class="field"><span x-text="$store.app.ask.label"></span>
            <textarea rows="3" maxlength="500" x-model="$store.app.ask.value" x-bind:placeholder="$store.app.ask.placeholder" x-init="$nextTick(() => $el.focus())"></textarea>
            <small class="bad-t" x-show="$store.app.ask.error" x-text="$store.app.ask.error"></small>
          </label>
        </template>
        <div class="row" style="justify-content:flex-end">
          <button type="button" class="btn ghost" x-on:click="answer(false)" x-text="$store.i.t('common.cancel')"></button>
          <button type="button" class="btn" x-bind:class="$store.app.ask.danger ? 'danger' : 'pri'" x-on:click="answer(true)" x-text="$store.app.ask.yes" x-init="$nextTick(() => { if (!$store.app.ask.input) $el.focus() })"></button>
        </div>
      </div>
    </div>
  </template>
</div>
