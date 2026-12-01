{{-- Selling: my listings with batches (FEFO + shelf-life shown), new listing, add batch. --}}
<div class="stack" x-data="inventory()" x-on:ch-stock.window="load()">
  <div class="kpis">
    <div class="kpi"><span class="kpi-ico"><svg class="ico"><use href="#i-layers"/></svg></span><div><b x-text="groups.length"></b><small x-text="$store.i.t('inv.kpi_listings')"></small></div></div>
    <div class="kpi"><span class="kpi-ico"><svg class="ico"><use href="#i-box"/></svg></span><div><b x-text="totals.onHand"></b><small x-text="$store.i.t('inv.on_hand')"></small></div></div>
    <div class="kpi ok"><span class="kpi-ico"><svg class="ico"><use href="#i-check"/></svg></span><div><b x-text="totals.sellable"></b><small x-text="$store.i.t('inv.sellable')"></small></div></div>
    <div class="kpi" x-bind:class="{ warn: totals.near > 0 }"><span class="kpi-ico"><svg class="ico"><use href="#i-alert"/></svg></span><div><b x-text="totals.near + totals.expired"></b><small x-text="$store.i.t('inv.kpi_risk')"></small></div></div>
  </div>

  <div class="row between wrap">
    <p class="notice grow"><svg class="ico"><use href="#i-clock"/></svg><span x-text="$store.i.t('inv.shelf_note', { n: minShelf })"></span></p>
    <button type="button" class="btn primary" x-on:click="creating = !creating">
      <svg class="ico"><use href="#i-plus"/></svg><span x-text="$store.i.t('inv.new_listing')"></span>
    </button>
  </div>

  {{-- new listing --}}
  <form class="card stack" x-show="creating" x-cloak x-on:submit.prevent="createListing()">
    <h3 x-text="$store.i.t('inv.new_listing')"></h3>
    <div class="field" x-show="!medicine">
      <span x-text="$store.i.t('inv.find_medicine')"></span>
      <input type="search" x-model="q" x-on:input.debounce.300ms="searchMeds()" x-bind:placeholder="$store.i.t('inv.find_ph')">
      <ul class="pick-list" x-show="meds.length" x-cloak>
        <template x-for="m in meds" x-bind:key="m.id">
          <li><button type="button" x-on:click="pick(m)">
            <strong x-text="m.name"></strong>
            <span class="muted small" x-text="[m.strength, m.form, m.generic_name].filter(Boolean).join(' · ')"></span>
            <span class="badge rx" x-show="m.requires_prescription">Rx</span>
          </button></li>
        </template>
      </ul>
      <small class="muted" x-text="$store.i.t('inv.ask_admin')"></small>
    </div>
    <div class="chip big" x-show="medicine" x-cloak>
      <svg class="ico"><use href="#i-pill"/></svg>
      <strong x-text="medicine ? medicine.name : ''"></strong>
      <span class="muted" x-text="medicine ? [medicine.strength, medicine.form].filter(Boolean).join(' · ') : ''"></span>
      <button type="button" class="icon-btn" x-on:click="medicine = null" x-bind:aria-label="$store.i.t('common.remove')"><svg class="ico sm"><use href="#i-x"/></svg></button>
    </div>
    <div class="grid cols-2">
      <label class="field"><span x-text="$store.i.t('inv.price')"></span><input type="text" inputmode="decimal" x-model="price" placeholder="0.00"></label>
      <label class="field"><span x-text="$store.i.t('inv.moq')"></span><input type="number" min="1" x-model="moq"></label>
    </div>
    <div class="row actions">
      <button type="button" class="btn ghost" x-on:click="creating = false" x-text="$store.i.t('common.cancel')"></button>
      <button type="submit" class="btn primary" x-bind:disabled="saving" x-text="$store.i.t('common.save')"></button>
    </div>
  </form>

  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="empty card" x-show="!loading && groups.length === 0" x-cloak>
    <svg class="ico xl"><use href="#i-box"/></svg>
    <p x-text="$store.i.t('inv.empty')"></p>
  </div>

  <template x-for="g in groups" x-bind:key="g.listing_id">
    <article class="card listing">
      <header class="listing-head">
        <span class="line-ico" x-bind:class="'tint-' + (g.listing_id % 4)"><svg class="ico"><use href="#i-pill"/></svg></span>
        <div class="grow">
          <h3 x-text="g.name + (g.strength ? ' · ' + g.strength : '')"></h3>
          <p class="muted small"><strong x-text="$store.i.money(g.unit_price_cents)"></strong> · <span x-text="$store.i.t('shop.moq', { n: g.min_order_qty })"></span></p>
        </div>
        <div class="stats">
          <span class="stat"><b x-text="onHand(g)"></b><small x-text="$store.i.t('inv.on_hand')"></small></span>
          <span class="stat ok"><b x-text="sellable(g)"></b><small x-text="$store.i.t('inv.sellable')"></small></span>
        </div>
      </header>

      <div class="table-wrap listing-body" x-show="g.batches.length">
        <table class="table">
          <thead><tr>
            <th x-text="$store.i.t('inv.batch')"></th><th x-text="$store.i.t('inv.expiry')"></th>
            <th class="num" x-text="$store.i.t('inv.qty')"></th><th x-text="$store.i.t('orders.status')"></th>
          </tr></thead>
          <tbody>
            <template x-for="b in g.batches" x-bind:key="b.batch_id">
              <tr>
                <td x-text="b.batch_no"></td>
                <td x-text="b.expiry_date"></td>
                <td class="num" x-text="b.qty_on_hand"></td>
                <td><span class="badge" x-bind:class="'shelf-' + shelf(b).state" x-text="$store.i.t('shelf.' + shelf(b).state, { n: shelf(b).days })"></span></td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
      <p class="warn small pad" x-show="g.batches.length === 0"><svg class="ico sm"><use href="#i-alert"/></svg> <span x-text="$store.i.t('inv.no_batches')"></span></p>

      <div class="listing-foot">
      <form class="batch-form" x-show="batch.listing_id === g.listing_id" x-cloak x-on:submit.prevent="addBatch()">
        <input type="text" x-model="batch.batch_no" x-bind:placeholder="$store.i.t('inv.batch')">
        <input type="date" x-model="batch.expiry" x-bind:aria-label="$store.i.t('inv.expiry')">
        <input type="number" min="1" x-model="batch.qty" x-bind:placeholder="$store.i.t('inv.qty')">
        <button type="submit" class="btn primary sm" x-bind:disabled="saving" x-text="$store.i.t('common.save')"></button>
        <button type="button" class="btn ghost sm" x-on:click="batch.listing_id = null" x-text="$store.i.t('common.cancel')"></button>
      </form>
      <div x-show="batch.listing_id !== g.listing_id">
        <button type="button" class="btn sm" x-on:click="startBatch(g.listing_id)"><svg class="ico"><use href="#i-plus"/></svg><span x-text="$store.i.t('inv.add_batch')"></span></button>
      </div>
      </div>
    </article>
  </template>
</div>
