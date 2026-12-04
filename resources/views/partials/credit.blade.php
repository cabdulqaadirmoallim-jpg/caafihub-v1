{{-- Business credit ("pay later"): what my suppliers give me, and the credit book of what I give my business buyers. --}}
<div class="stack loose" x-data="credit()" x-on:ch-orders.window="load()" x-on:ch-credit.window="load()">
  <div class="head"><div>
    <h2 x-text="$store.i.t('tab.credit')"></h2>
    <p class="muted small" x-text="$store.i.t('credit.intro')"></p>
  </div></div>
  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>

  <div class="empty panel" x-show="!loading && !received.length && !given.length && !candidates.length" x-cloak>
    <svg class="ico xl"><use href="#i-wallet"/></svg>
    <p x-text="$store.i.t('credit.empty')"></p>
  </div>

  {{-- credit I have from my suppliers --}}
  <section class="stack" x-show="received.length" x-cloak>
    <h3 x-text="$store.i.t('credit.received')"></h3>
    <template x-for="c in received" x-bind:key="c.id">
      <article class="panel stack tight">
        <div class="row wrap">
          <strong class="grow" x-text="c.other_name"></strong>
          <span class="pill info" x-text="$store.i.t('credit.terms', { n: c.terms_days })"></span>
          <span class="pill" x-show="!c.active" x-text="$store.i.t('credit.paused')"></span>
        </div>
        <div class="meter" x-bind:class="{ hi: usedPct(c) > 90 }" x-show="c.active"><i x-bind:style="'width:' + usedPct(c) + '%'"></i></div>
        <div class="row wrap between small">
          <span><span class="muted" x-text="$store.i.t('credit.owed')"></span> <b class="price" x-text="$store.i.money(c.owed_cents)"></b></span>
          <span><span class="muted" x-text="$store.i.t('credit.available')"></span> <b class="price ok-t" x-text="$store.i.money(c.available_cents)"></b></span>
          <span><span class="muted" x-text="$store.i.t('credit.limit')"></span> <b class="price" x-text="$store.i.money(c.limit_cents)"></b></span>
        </div>
        <p class="alert err small" x-show="c.overdue_cents > 0" x-text="$store.i.t('credit.overdue_buyer', { amount: $store.i.money(c.overdue_cents) })"></p>
      </article>
    </template>
  </section>

  {{-- credit book: credit I give my business buyers --}}
  <section class="panel stack" x-show="given.length || candidates.length" x-cloak>
    <div><h3 x-text="$store.i.t('credit.book')"></h3><p class="muted small" x-text="$store.i.t('credit.given_d')"></p></div>
    <div class="tbl-wrap" x-show="given.length">
      <table class="tbl stack-sm">
        <thead><tr>
          <th x-text="$store.i.t('orders.buyer')"></th><th class="num" x-text="$store.i.t('credit.limit')"></th><th class="num" x-text="$store.i.t('credit.owed_to_you')"></th>
          <th x-text="$store.i.t('credit.used')"></th><th x-text="$store.i.t('orders.status')"></th><th></th>
        </tr></thead>
        <tbody>
          <template x-for="c in given" x-bind:key="c.id">
            <tr>
              <td><strong x-text="c.other_name"></strong><div class="tiny muted" x-text="[c.other_district, c.other_city].filter(Boolean).join(', ')"></div></td>
              <td class="num price" x-text="$store.i.money(c.limit_cents)"></td>
              <td class="num price" x-text="$store.i.money(c.owed_cents)"></td>
              <td style="min-width:120px"><div class="meter" x-bind:class="{ hi: usedPct(c) > 90 }"><i x-bind:style="'width:' + usedPct(c) + '%'"></i></div></td>
              <td>
                <span class="pill bad" x-show="c.overdue_cents > 0" x-text="$store.i.t('credit.overdue') + ' ' + $store.i.money(c.overdue_cents)"></span>
                <span class="pill" x-show="!c.active && !c.overdue_cents" x-text="$store.i.t('credit.paused')"></span>
                <span class="pill ok" x-show="c.active && !c.overdue_cents" x-text="$store.i.t('credit.good')"></span>
              </td>
              <td class="num"><button type="button" class="btn ghost sm" x-on:click="edit(c)" x-text="$store.i.t('common.edit')"></button></td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
    <div class="stack tight" x-show="candidates.length">
      <strong class="small" x-text="$store.i.t('credit.can_give')"></strong>
      <template x-for="b in candidates" x-bind:key="'c' + b.id">
        <div class="row wrap" style="border-top:1px solid var(--line);padding-top:8px">
          <strong class="grow" x-text="b.name"></strong>
          <span class="pill" x-text="$store.i.t('type.' + b.org_type)"></span>
          <button type="button" class="btn pri sm" x-on:click="edit(b)"><svg class="ico sm"><use href="#i-plus"/></svg><span x-text="$store.i.t('credit.give')"></span></button>
        </div>
      </template>
    </div>
  </section>

  {{-- set / change a credit line --}}
  <div class="scrim" x-show="form" x-cloak x-on:click.self="form = null" x-on:keydown.escape.window="if (!$store.app.ask) { form = null }">
    <form class="drawer" role="dialog" aria-modal="true" aria-labelledby="cl-title" x-on:submit.prevent="save()">
      <template x-if="form">
        <div style="display:contents">
          <div class="dh"><h3 id="cl-title" x-text="form.name"></h3><span class="sp"></span>
            <button type="button" class="icon-btn" x-on:click="form = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button></div>
          <div class="db">
            <label class="field"><span x-text="$store.i.t('credit.limit')"></span>
              <input type="text" inputmode="decimal" x-model="form.limit" placeholder="0.00">
              <small x-text="$store.i.t('credit.limit_help')"></small></label>
            <label class="field"><span x-text="$store.i.t('credit.terms_label')"></span>
              <select x-model.number="form.terms">
                <template x-for="n in termOptions" x-bind:key="n">
                  <option x-bind:value="n" x-text="$store.i.t('credit.days', { n: n })" x-bind:selected="n === form.terms"></option>
                </template>
              </select></label>
            <label class="check"><input type="checkbox" x-model="form.active"><span x-text="$store.i.t('credit.active')"></span></label>
          </div>
          <div class="df"><button type="submit" class="btn pri block" x-bind:disabled="saving" x-text="$store.i.t('common.save')"></button></div>
        </div>
      </template>
    </form>
  </div>
</div>
