{{-- Super Admin: commission & fee management. Every figure comes from the server; changes are dated versions with a reason. --}}
<template x-if="$store.app.canTab('fees')">
<section x-show="tab === 'fees'" class="stack loose" x-data="adminFees()">
  <div class="head"><div>
    <h2 x-text="$store.i.t('fee.title')"></h2>
    <p class="muted" x-text="$store.i.t('fee.help')"></p>
  </div></div>
  <p class="alert err" role="alert" x-show="err" x-text="err"></p>

  {{-- master switch: fees apply to new orders only after an explicit activation --}}
  <template x-if="data">
    <div class="panel stack fee-switch" x-bind:class="active ? 'on' : 'off'">
      <div class="row between wrap">
        <div class="grow"><h3 x-text="active ? $store.i.t('fee.is_on') : $store.i.t('fee.is_off')"></h3>
          <p class="muted small" x-text="active ? $store.i.t('fee.on_d', { since: data.activation.since || '', by: data.activation.by || '—' }) : $store.i.t('fee.off_d')"></p></div>
        <button type="button" class="btn pri" x-show="!active && !act.open" x-on:click="act.open = true" x-text="$store.i.t('fee.activate')"></button>
        <button type="button" class="btn danger" x-show="active" x-on:click="deactivate()" x-text="$store.i.t('fee.deactivate')"></button>
      </div>
      <form class="stack" x-show="!active && act.open" x-on:submit.prevent="activate()" novalidate>
        <p class="alert info" x-text="$store.i.t('fee.act_warn')"></p>
        <label class="field"><span x-text="$store.i.t('fee.reason')"></span><textarea maxlength="500" x-model="act.reason"></textarea></label>
        <label class="field"><span x-text="$store.i.t('fee.type_word')"></span><input type="text" autocomplete="off" spellcheck="false" x-model="act.word" placeholder="ACTIVATE"></label>
        <p class="alert err" role="alert" x-show="act.err" x-text="act.err"></p>
        <div class="row" style="gap:8px"><button type="submit" class="btn pri" x-bind:disabled="busy" x-text="$store.i.t('fee.activate')"></button>
          <button type="button" class="btn ghost" x-on:click="act.open = false" x-text="$store.i.t('common.cancel')"></button></div>
      </form>
    </div>
  </template>

  {{-- revenue --}}
  <div class="panel stack">
    <div class="row between wrap">
      <h3 x-text="$store.i.t('fee.revenue')"></h3>
      <label class="row" style="gap:8px"><span class="muted small" x-text="$store.i.t('fee.period')"></span>
        <select x-model.number="days" x-on:change="loadRev()"><option value="7" x-text="$store.i.t('fee.days', { n: 7 })"></option>
          <option value="30" x-text="$store.i.t('fee.days', { n: 30 })"></option><option value="90" x-text="$store.i.t('fee.days', { n: 90 })"></option></select></label>
    </div>
    <template x-if="rev">
      <div class="stack">
        <div class="kpis">
          <div class="kpi"><b class="price" x-text="$store.i.money(rev.totals.revenue_cents)"></b><span x-text="$store.i.t('fee.k_revenue')"></span></div>
          <div class="kpi"><b x-text="rev.totals.orders"></b><span x-text="$store.i.t('fee.k_orders')"></span></div>
          <div class="kpi"><b class="price" x-text="$store.i.money(rev.totals.commission_cents)"></b><span x-text="$store.i.t('fee.k_commission')"></span></div>
          <div class="kpi"><b class="price" x-text="$store.i.money(rev.totals.app_fee_cents)"></b><span x-text="$store.i.t('fee.k_appfee')"></span></div>
          <div class="kpi"><b class="price" x-text="$store.i.money(rev.earned.revenue_cents)"></b><span x-text="$store.i.t('fee.k_earned')"></span></div>
          <div class="kpi" x-bind:class="{ alertk: rev.collection.to_collect_cents > 0 }"><b class="price" x-text="$store.i.money(rev.collection.to_collect_cents)"></b><span x-text="$store.i.t('fee.k_collect')"></span></div>
        </div>
        <p class="muted small" x-text="$store.i.t('fee.rev_note', { held: $store.i.money(rev.collection.held_cents) })"></p>
      </div>
    </template>
  </div>

  <div class="grid fee-grid">
    {{-- commission by who buys --}}
    <div class="panel stack">
      <h3 x-text="$store.i.t('fee.commission_t')"></h3>
      <p class="muted small" x-text="$store.i.t('fee.commission_d')"></p>
      <template x-for="ch in channels" x-bind:key="ch">
        <div class="fee-row">
          <div class="grow"><b x-text="$store.i.t('fee.ch_' + ch)"></b><div class="muted small" x-text="$store.i.t('fee.chd_' + ch)"></div></div>
          <strong class="fee-big" x-text="pct(rule('default', ch) && rule('default', ch).bps)"></strong>
          <button type="button" class="btn sm" x-on:click="open('default', rule('default', ch))" x-bind:disabled="!rule('default', ch)" x-text="$store.i.t('fee.change')"></button>
        </div>
      </template>
    </div>

    {{-- customer and business app fee --}}
    <div class="panel stack">
      <h3 x-text="$store.i.t('fee.appfee_t')"></h3>
      <p class="muted small" x-text="$store.i.t('fee.appfee_d')"></p>
      <template x-for="ch in ['b2c', 'b2b']" x-bind:key="ch">
        <div class="fee-row">
          <div class="grow"><b x-text="$store.i.t('fee.ch_' + ch)"></b>
            <div class="muted small" x-show="fee(ch)" x-text="fee(ch) ? [
              fee(ch).small_order_below_cents ? $store.i.t('fee.ex_small', { amount: $store.i.money(fee(ch).small_order_below_cents) }) : '',
              fee(ch).first_order_free ? $store.i.t('fee.ex_first') : ''].filter(Boolean).join(' · ') || $store.i.t('fee.ex_none') : ''"></div></div>
          <strong class="fee-big" x-text="fee(ch) ? (fee(ch).enabled ? $store.i.money(fee(ch).fixed_cents) : $store.i.t('fee.off')) : '—'"></strong>
          <button type="button" class="btn sm" x-on:click="open('appfee', ch)" x-text="$store.i.t('fee.change')"></button>
        </div>
      </template>
      <p class="muted small" x-text="$store.i.t('fee.delivery_note')"></p>
    </div>
  </div>

  <div class="grid fee-grid">
    {{-- special rates --}}
    <div class="panel stack">
      <div class="row between"><h3 x-text="$store.i.t('fee.special_t')"></h3>
        <div class="row" style="gap:6px"><button type="button" class="btn sm" x-on:click="open('category')" x-text="$store.i.t('fee.add_cat')"></button>
          <button type="button" class="btn sm" x-on:click="open('seller')" x-text="$store.i.t('fee.add_seller')"></button></div></div>
      <p class="muted small" x-text="$store.i.t('fee.special_d')"></p>
      <p class="muted" x-show="!categoryRules.length && !sellerRules.length" x-text="$store.i.t('fee.special_none')"></p>
      <template x-for="r in sellerRules.concat(categoryRules)" x-bind:key="r.id">
        <div class="fee-row">
          <div class="grow"><b x-text="label(r)"></b><div class="muted small" x-text="r.reason"></div></div>
          <strong class="fee-big" x-text="pct(r.bps)"></strong>
          <button type="button" class="btn sm danger" x-on:click="remove(r)" x-text="$store.i.t('fee.remove')"></button>
        </div>
      </template>
    </div>

    {{-- live preview (worked out by the server) --}}
    <div class="panel stack">
      <h3 x-text="$store.i.t('fee.preview_t')"></h3>
      <div class="row wrap" style="gap:10px">
        <label class="field grow"><span x-text="$store.i.t('fee.who')"></span>
          <select x-model="pv.channel" x-on:change="preview()"><template x-for="ch in channels" x-bind:key="ch"><option x-bind:value="ch" x-text="$store.i.t('fee.ch_' + ch)"></option></template></select></label>
        <label class="field" style="width:130px"><span x-text="$store.i.t('fee.goods_value')"></span>
          <input type="text" inputmode="decimal" x-model="pv.amount" x-on:input="preview()"></label>
      </div>
      <div class="row wrap" style="gap:10px">
        <label class="field grow"><span x-text="$store.i.t('fee.seller_opt')"></span>
          <select x-model="pv.seller" x-on:change="preview()"><option value="" x-text="$store.i.t('fee.any_seller')"></option>
            <template x-for="o in sellers" x-bind:key="o.id"><option x-bind:value="o.id" x-text="o.name"></option></template></select></label>
        <label class="row" style="gap:6px;align-self:flex-end;min-height:44px"><input type="checkbox" x-model="pv.rx" x-on:change="preview()"><span x-text="$store.i.t('fee.cat_prescription')"></span></label>
      </div>
      <p class="alert err" x-show="pvErr" x-text="pvErr"></p>
      <p class="alert info" x-show="pvr && !pvr.fees_active" x-text="$store.i.t('fee.pv_off')"></p>
      <template x-if="pvr">
        <dl class="facts">
          <div><dt x-text="$store.i.t('fee.goods')"></dt><dd x-text="$store.i.money(pvr.subtotal_cents)"></dd></div>
          <div><dt x-text="$store.i.t('fee.app_fee')"></dt><dd x-text="pvr.app_fee_exemption ? $store.i.t('fee.free') + ' (' + $store.i.t('fee.why_' + pvr.app_fee_exemption) + ')' : $store.i.money(pvr.app_fee_cents)"></dd></div>
          <div><dt><b x-text="$store.i.t('fee.buyer_pays')"></b></dt><dd><b x-text="$store.i.money(pvr.buyer_total_cents)"></b></dd></div>
          <div><dt x-text="$store.i.t('fee.commission') + ' (' + CH.bpsToPct(pvr.lines[0].bps) + '% · ' + $store.i.t('fee.src_' + pvr.lines[0].source) + ')'"></dt><dd x-text="$store.i.money(pvr.commission_cents)"></dd></div>
          <div><dt x-text="$store.i.t('fee.payout')"></dt><dd x-text="$store.i.money(pvr.seller_payout_cents)"></dd></div>
          <div><dt><b x-text="$store.i.t('fee.k_revenue')"></b></dt><dd><b class="price" x-text="$store.i.money(pvr.revenue_cents)"></b></dd></div>
        </dl>
      </template>
    </div>
  </div>

  {{-- scheduled changes --}}
  <div class="panel stack" x-show="scheduled.length">
    <h3 x-text="$store.i.t('fee.scheduled_t')"></h3>
    <template x-for="r in scheduled" x-bind:key="r.kind + r.id">
      <div class="fee-row">
        <div class="grow"><b x-text="r.kind === 'commission' ? label(r) : $store.i.t('fee.ch_' + r.channel) + ' · ' + $store.i.t('fee.app_fee')"></b>
          <div class="muted small" x-text="$store.i.t('fee.starts', { at: new Date(r.effective_from).toLocaleString() }) + ' · ' + r.reason"></div></div>
        <strong class="fee-big" x-text="r.kind === 'commission' ? (r.bps === null ? $store.i.t('fee.removed') : pct(r.bps)) : (r.enabled ? $store.i.money(r.fixed_cents) : $store.i.t('fee.off'))"></strong>
        <button type="button" class="btn sm danger" x-on:click="cancel(r)" x-text="$store.i.t('fee.cancel')"></button>
      </div>
    </template>
  </div>

  {{-- history --}}
  <div class="panel stack">
    <h3 x-text="$store.i.t('fee.history_t')"></h3>
    <p class="muted" x-show="!log.length" x-text="$store.i.t('fee.history_none')"></p>
    <div class="tbl-wrap" x-show="log.length">
      <table class="tbl stack-sm">
        <thead><tr><th x-text="$store.i.t('admin.when')"></th><th x-text="$store.i.t('fee.who_changed')"></th><th x-text="$store.i.t('fee.what')"></th><th x-text="$store.i.t('fee.reason')"></th></tr></thead>
        <tbody>
          <template x-for="a in log" x-bind:key="a.id">
            <tr><td class="nowrap" x-text="a.created_at"></td><td x-text="a.admin_name || '—'"></td><td x-text="logText(a)"></td><td x-text="(a.details && a.details.reason) || '—'"></td></tr>
          </template>
        </tbody>
      </table>
    </div>
    <p class="muted small" x-text="$store.i.t('fee.locked_note')"></p>
  </div>

  {{-- change form --}}
  <div class="scrim" x-show="ed.type" x-cloak x-on:click.self="ed.type = null" x-on:keydown.escape.window="if (!$store.app.ask) { ed.type = null }">
    <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="fee-ed-title">
      <template x-if="ed.type">
        <form style="display:contents" x-on:submit.prevent="save()" novalidate>
          <div class="dh"><h3 id="fee-ed-title" x-text="$store.i.t('fee.ed_' + ed.type)"></h3><span class="sp"></span>
            <button type="button" class="icon-btn" x-on:click="ed.type = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button></div>
          <div class="db stack">
            <template x-if="ed.type === 'default'"><p class="panel"><b x-text="$store.i.t('fee.ch_' + ed.channel)"></b></p></template>
            <template x-if="ed.type === 'category'">
              <div class="stack">
                <label class="field"><span x-text="$store.i.t('fee.who')"></span>
                  <select x-model="ed.channel"><template x-for="ch in channels" x-bind:key="ch"><option x-bind:value="ch" x-text="$store.i.t('fee.ch_' + ch)"></option></template></select></label>
                <label class="field"><span x-text="$store.i.t('fee.category')"></span>
                  <select x-model="ed.category"><option value="prescription" x-text="$store.i.t('fee.cat_prescription')"></option><option value="otc" x-text="$store.i.t('fee.cat_otc')"></option></select></label>
              </div>
            </template>
            <template x-if="ed.type === 'seller'">
              <label class="field"><span x-text="$store.i.t('fee.seller')"></span>
                <select x-model="ed.seller"><option value="" x-text="$store.i.t('fee.pick_seller')"></option>
                  <template x-for="o in sellers" x-bind:key="o.id"><option x-bind:value="o.id" x-text="o.name + ' (' + $store.i.t('type.' + o.org_type) + ')'"></option></template></select></label>
            </template>
            <template x-if="ed.type !== 'appfee'">
              <label class="field"><span x-text="$store.i.t('fee.rate')"></span>
                <div class="row" style="gap:8px"><input type="text" inputmode="decimal" x-model="ed.pct" style="max-width:120px" placeholder="5"><b>%</b></div>
                <small x-text="$store.i.t('fee.rate_help')"></small></label>
            </template>
            <template x-if="ed.type === 'appfee'">
              <div class="stack">
                <p class="panel"><b x-text="$store.i.t('fee.ch_' + ed.channel)"></b></p>
                <label class="row" style="gap:8px"><input type="checkbox" x-model="ed.enabled"><span x-text="$store.i.t('fee.enable')"></span></label>
                <label class="field" x-show="ed.enabled"><span x-text="$store.i.t('fee.fixed')"></span>
                  <div class="row" style="gap:8px"><b>$</b><input type="text" inputmode="decimal" x-model="ed.fee" style="max-width:120px"></div></label>
                <label class="row" style="gap:8px" x-show="ed.enabled"><input type="checkbox" x-model="ed.belowOn"><span x-text="$store.i.t('fee.small_toggle')"></span></label>
                <label class="field" x-show="ed.enabled && ed.belowOn"><span x-text="$store.i.t('fee.small_below')"></span>
                  <div class="row" style="gap:8px"><b>$</b><input type="text" inputmode="decimal" x-model="ed.below" style="max-width:120px"></div></label>
                <label class="row" style="gap:8px" x-show="ed.enabled"><input type="checkbox" x-model="ed.first"><span x-text="$store.i.t('fee.first_toggle')"></span></label>
              </div>
            </template>
            <fieldset class="field" style="border:0;padding:0;margin:0">
              <legend class="lbl" x-text="$store.i.t('fee.when')"></legend>
              <label class="opt" x-bind:class="{ on: ed.when === 'now' }"><input type="radio" value="now" x-model="ed.when"><span x-text="$store.i.t('fee.now')"></span></label>
              <label class="opt" x-bind:class="{ on: ed.when === 'later' }"><input type="radio" value="later" x-model="ed.when"><span x-text="$store.i.t('fee.later')"></span></label>
              <input type="datetime-local" x-show="ed.when === 'later'" x-model="ed.at">
            </fieldset>
            <label class="field"><span x-text="$store.i.t('fee.reason')"></span>
              <textarea maxlength="500" x-model="ed.reason" required></textarea></label>
            <p class="alert err" role="alert" x-show="edErr" x-text="edErr"></p>
            <p class="alert info" x-text="$store.i.t('fee.locked_note')"></p>
          </div>
          <div class="df"><button type="submit" class="btn pri block" x-bind:disabled="busy" x-text="busy ? $store.i.t('common.loading') : $store.i.t('common.save')"></button></div>
        </form>
      </template>
    </aside>
  </div>
</section>
</template>
