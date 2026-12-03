{{-- Business credit ("pay later"): what sellers have given me, and what I give my business buyers. --}}
<div class="stack" x-data="credit()" x-on:ch-orders.window="load()" x-on:ch-credit.window="load()">
  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>

  <div class="empty card" x-show="!loading && !received.length && !given.length && !candidates.length" x-cloak>
    <svg class="ico xl"><use href="#i-wallet"/></svg>
    <p x-text="$store.i.t('credit.empty')"></p>
  </div>

  {{-- credit I have from my suppliers --}}
  <section class="stack" x-show="received.length" x-cloak>
    <h2 x-text="$store.i.t('credit.received')"></h2>
    <template x-for="c in received" x-bind:key="c.id">
      <article class="card credit-card" x-bind:class="{ off: !c.active, late: c.overdue_cents > 0 }">
        <header class="row between">
          <strong x-text="c.other_name"></strong>
          <span class="badge" x-show="!c.active" x-text="$store.i.t('credit.paused')"></span>
        </header>
        <div class="meter-bar" x-show="c.active"><i x-bind:style="'width:' + usedPct(c) + '%'"></i></div>
        <dl class="facts three">
          <div><dt x-text="$store.i.t('credit.limit')"></dt><dd x-text="$store.i.money(c.limit_cents)"></dd></div>
          <div><dt x-text="$store.i.t('credit.owed')"></dt><dd x-text="$store.i.money(c.owed_cents)"></dd></div>
          <div><dt x-text="$store.i.t('credit.available')"></dt><dd class="ok" x-text="$store.i.money(c.available_cents)"></dd></div>
        </dl>
        <p class="muted small" x-text="$store.i.t('credit.terms', { n: c.terms_days })"></p>
        <p class="alert err small" x-show="c.overdue_cents > 0" x-text="$store.i.t('credit.overdue_buyer', { amount: $store.i.money(c.overdue_cents) })"></p>
      </article>
    </template>
  </section>

  {{-- credit I give my business buyers --}}
  <section class="stack" x-show="given.length || candidates.length" x-cloak>
    <h2 x-text="$store.i.t('credit.given')"></h2>
    <p class="muted small" x-text="$store.i.t('credit.given_d')"></p>
    <template x-for="c in given" x-bind:key="c.id">
      <article class="card credit-card" x-bind:class="{ off: !c.active, late: c.overdue_cents > 0 }">
        <header class="row between">
          <div>
            <strong x-text="c.other_name"></strong>
            <span class="muted small" x-text="[c.other_district, c.other_city].filter(Boolean).join(', ')"></span>
          </div>
          <button type="button" class="btn sm" x-on:click="edit(c)" x-text="$store.i.t('common.edit')"></button>
        </header>
        <dl class="facts three">
          <div><dt x-text="$store.i.t('credit.limit')"></dt><dd x-text="$store.i.money(c.limit_cents)"></dd></div>
          <div><dt x-text="$store.i.t('credit.owed_to_you')"></dt><dd x-text="$store.i.money(c.owed_cents)"></dd></div>
          <div><dt x-text="$store.i.t('credit.overdue')"></dt><dd x-bind:class="{ bad: c.overdue_cents > 0 }" x-text="$store.i.money(c.overdue_cents)"></dd></div>
        </dl>
        <p class="muted small">
          <span x-text="$store.i.t('credit.terms', { n: c.terms_days })"></span>
          <span class="badge" x-show="!c.active" x-text="$store.i.t('credit.paused')"></span>
        </p>
      </article>
    </template>

    <template x-for="b in candidates" x-bind:key="'c' + b.id">
      <div class="card row between candidate">
        <div>
          <strong x-text="b.name"></strong>
          <span class="badge" x-text="$store.i.t('type.' + b.org_type)"></span>
        </div>
        <button type="button" class="btn sm primary" x-on:click="edit(b)">
          <svg class="ico sm"><use href="#i-plus"/></svg><span x-text="$store.i.t('credit.give')"></span>
        </button>
      </div>
    </template>
  </section>

  {{-- set / change a credit line --}}
  <div class="overlay" x-show="form" x-cloak x-transition.opacity x-on:click.self="form = null" x-on:keydown.escape.window="form = null">
    <form class="sheet" role="dialog" aria-modal="true" x-show="form" x-on:submit.prevent="save()">
      <template x-if="form">
        <div class="stack">
          <header class="row between">
            <h2 x-text="form.name"></h2>
            <button type="button" class="icon-btn" x-on:click="form = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
          </header>
          <label class="field"><span x-text="$store.i.t('credit.limit')"></span>
            <input type="text" inputmode="decimal" x-model="form.limit" placeholder="0.00">
            <small class="muted" x-text="$store.i.t('credit.limit_help')"></small>
          </label>
          <label class="field"><span x-text="$store.i.t('credit.terms_label')"></span>
            <select class="select" x-model.number="form.terms">
              <template x-for="n in termOptions" x-bind:key="n">
                <option x-bind:value="n" x-text="$store.i.t('credit.days', { n: n })" x-bind:selected="n === form.terms"></option>
              </template>
            </select>
          </label>
          <label class="radio"><input type="checkbox" x-model="form.active"><span x-text="$store.i.t('credit.active')"></span></label>
          <button type="submit" class="btn primary block" x-bind:disabled="saving" x-text="$store.i.t('common.save')"></button>
        </div>
      </template>
    </form>
  </div>
</div>
