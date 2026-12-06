{{-- pharmacist: prescriptions sent to this pharmacy / clinic --}}
<div class="stack" x-data="rxQueue()">
  <div class="head"><div>
    <h2 x-text="$store.i.t('rx.queue_t')"></h2>
    <p class="muted" x-text="$store.i.t('rx.queue_d')"></p>
  </div><button type="button" class="btn ghost sm" x-on:click="reload()" x-text="$store.i.t('admin.refresh')"></button></div>
  <div class="segs">
    <template x-for="f in ['pending','approved','rejected','all']" x-bind:key="f">
      <button type="button" class="seg" x-bind:class="{ on: filter === f }" x-on:click="filter = f" x-text="f === 'all' ? $store.i.t('orders.all') : $store.i.t('rx.st_' + f)"></button>
    </template>
  </div>
  <div class="panel">
    <p class="muted" x-show="!rows.length" x-text="$store.i.t('rx.none')"></p>
    <div class="tbl-wrap" x-show="rows.length">
      <table class="tbl stack-sm">
        <thead><tr><th>#</th><th x-text="$store.i.t('inv.medicine')"></th><th class="num" x-text="$store.i.t('orders.qty')"></th><th x-text="$store.i.t('orders.placed_at')"></th><th x-text="$store.i.t('orders.status')"></th><th></th></tr></thead>
        <tbody>
          <template x-for="r in rows" x-bind:key="r.id">
            <tr>
              <td><b x-text="'#' + r.id"></b></td>
              <td x-text="r.medicine_name + (r.strength ? ' ' + r.strength : '')"></td>
              <td class="num" x-text="r.requested_qty"></td>
              <td class="nowrap" x-text="r.created_at"></td>
              <td><span class="pill" x-bind:class="'rx-' + r.status" x-text="$store.i.t('rx.st_' + r.status)"></span></td>
              <td class="num">
                <button type="button" class="btn sm" x-on:click="doc(r)" x-text="$store.i.t('rx.view')"></button>
                <button type="button" class="btn pri sm" x-show="r.status === 'pending'" x-on:click="start(r)" x-text="$store.i.t('rx.review')"></button>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
  </div>

  <div class="scrim" x-show="open" x-cloak x-on:click.self="open = null" x-on:keydown.escape.window="if (!$store.app.ask) { open = null }">
    <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="rx-rv-title">
      <template x-if="open">
        <form style="display:contents" x-on:submit.prevent="review()" novalidate>
          <div class="dh">
            <h3 id="rx-rv-title" x-text="$store.i.t('rx.review') + ' #' + open.id"></h3><span class="sp"></span>
            <button type="button" class="icon-btn" x-on:click="open = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
          </div>
          <div class="db stack">
            <div class="panel row between">
              <div><b x-text="open.medicine_name + (open.strength ? ' ' + open.strength : '')"></b>
                <div class="muted small" x-text="$store.i.t('orders.qty') + ': ' + open.requested_qty"></div></div>
              <button type="button" class="btn sm" x-on:click="doc(open)" x-text="$store.i.t('rx.view')"></button>
            </div>
            <fieldset class="field" style="border:0;padding:0;margin:0">
              <legend class="lbl" x-text="$store.i.t('rx.decision')"></legend>
              <label class="opt" x-bind:class="{ on: decision === 'approved' }"><input type="radio" value="approved" x-model="decision"><span x-text="$store.i.t('rx.approve')"></span></label>
              <label class="opt" x-bind:class="{ on: decision === 'rejected' }"><input type="radio" value="rejected" x-model="decision"><span x-text="$store.i.t('rx.reject')"></span></label>
            </fieldset>
            <label class="field">
              <span x-text="$store.i.t('rx.reason')"></span>
              <textarea maxlength="1000" x-model="reason" required></textarea>
              <small x-text="$store.i.t('rx.reason_help')"></small>
            </label>
            <p class="alert err" role="alert" x-show="err" x-text="err"></p>
            <p class="alert info" x-text="$store.i.t('rx.not_yet_sell')"></p>
          </div>
          <div class="df"><button type="submit" class="btn pri block" x-bind:disabled="busy" x-text="busy ? $store.i.t('common.loading') : $store.i.t('rx.save_review')"></button></div>
        </form>
      </template>
    </aside>
  </div>
</div>
