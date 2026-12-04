{{-- Selling: my listings (price, minimum order, stock) and every batch by expiry (FEFO). --}}
<div class="stack loose" x-data="inventory()" x-on:ch-stock.window="load()">
  <div class="head">
    <div>
      <h2 x-text="$store.i.t('inv.title')"></h2>
      <p class="muted small" x-text="$store.i.t('inv.shelf_note', { n: minShelf })"></p>
    </div>
    <button type="button" class="btn pri" x-on:click="creating = true">
      <svg class="ico"><use href="#i-plus"/></svg><span x-text="$store.i.t('inv.new_listing')"></span>
    </button>
  </div>

  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>
  <div class="empty panel" x-show="!loading && groups.length === 0" x-cloak>
    <svg class="ico xl"><use href="#i-box"/></svg>
    <p x-text="$store.i.t('inv.empty')"></p>
  </div>

  <section class="panel" x-show="groups.length" x-cloak>
    <h3 style="margin-bottom:8px" x-text="$store.i.t('inv.products')"></h3>
    <div class="tbl-wrap">
      <table class="tbl stack-sm">
        <thead><tr>
          <th x-text="$store.i.t('inv.medicine')"></th><th class="num" x-text="$store.i.t('inv.price')"></th><th class="num" x-text="$store.i.t('inv.moq')"></th>
          <th class="num" x-text="$store.i.t('inv.on_hand')"></th><th class="num" x-text="$store.i.t('inv.sellable')"></th><th x-text="$store.i.t('orders.status')"></th><th></th>
        </tr></thead>
        <tbody>
          <template x-for="g in groups" x-bind:key="g.listing_id">
            <tr>
              <td><div class="row" style="flex-wrap:nowrap">
                <span class="art s40"><svg class="pack" width="34" height="34" x-bind:style="$store.pk.style(g.listing_id)"><use x-bind:href="$store.pk.kind(g.form)"/></svg></span>
                <strong x-text="g.name + (g.strength ? ' ' + g.strength : '')"></strong></div></td>
              <td class="num price" x-text="$store.i.money(g.unit_price_cents)"></td>
              <td class="num" x-text="g.min_order_qty"></td>
              <td class="num" x-text="onHand(g)"></td>
              <td class="num" x-text="sellable(g)"></td>
              <td><span class="pill" x-bind:class="sellable(g) > 0 ? 'ok' : 'bad'" x-text="sellable(g) > 0 ? $store.i.t('inv.on_sale') : (g.batches.length ? $store.i.t('inv.none_sellable') : $store.i.t('inv.no_stock'))"></span></td>
              <td class="num"><button type="button" class="btn sm" x-on:click="startBatch(g.listing_id)"><svg class="ico sm"><use href="#i-plus"/></svg><span x-text="$store.i.t('inv.add_batch')"></span></button></td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
  </section>

  <section class="panel" x-show="byExpiry.length" x-cloak>
    <h3 x-text="$store.i.t('inv.by_expiry')"></h3>
    <p class="muted small" style="margin:4px 0 10px" x-text="$store.i.t('inv.by_expiry_d')"></p>
    <div class="tbl-wrap">
      <table class="tbl stack-sm">
        <thead><tr>
          <th x-text="$store.i.t('inv.medicine')"></th><th x-text="$store.i.t('inv.batch')"></th><th class="num" x-text="$store.i.t('inv.qty')"></th>
          <th x-text="$store.i.t('inv.expiry')"></th><th x-text="$store.i.t('inv.next12')"></th>
        </tr></thead>
        <tbody>
          <template x-for="x in byExpiry" x-bind:key="x.b.batch_id">
            <tr>
              <td><strong x-text="x.g.name + (x.g.strength ? ' ' + x.g.strength : '')"></strong></td>
              <td x-text="x.b.batch_no"></td>
              <td class="num" x-text="x.b.qty_on_hand"></td>
              <td><span class="nowrap" x-text="x.b.expiry_date"></span>
                <span class="pill" x-bind:class="shelf(x.b).state === 'ok' ? 'ok' : (shelf(x.b).state === 'near' ? 'warn' : 'bad')" x-text="$store.i.t('shelf.' + shelf(x.b).state, { n: shelf(x.b).days })"></span></td>
              <td><div class="months" x-bind:class="monthsClass(x.b)" x-bind:aria-label="$store.i.t('inv.months_left', { n: Math.max(0, months(x.b)) })">
                <template x-for="i in 12" x-bind:key="i"><i x-bind:class="{ f: i <= months(x.b) }"></i></template>
              </div></td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
  </section>

  {{-- new listing --}}
  <div class="scrim" x-show="creating" x-cloak x-on:click.self="creating = false" x-on:keydown.escape.window="if (!$store.app.ask) { creating = false }">
    <form class="drawer" role="dialog" aria-modal="true" aria-labelledby="nl-title" x-on:submit.prevent="createListing()">
      <div class="dh"><h3 id="nl-title" x-text="$store.i.t('inv.new_listing')"></h3><span class="sp"></span>
        <button type="button" class="icon-btn" x-on:click="creating = false" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button></div>
      <div class="db">
        <div class="field" x-show="!medicine">
          <span x-text="$store.i.t('inv.find_medicine')"></span>
          <input type="search" x-model="q" x-on:input.debounce.300ms="searchMeds()" x-bind:placeholder="$store.i.t('inv.find_ph')">
          <div class="stack tight" x-show="meds.length" x-cloak>
            <template x-for="m in meds" x-bind:key="m.id">
              <button type="button" class="opt" x-on:click="pick(m)">
                <span class="grow"><strong x-text="m.name"></strong> <span class="muted small" x-text="[m.strength, m.form, m.generic_name].filter(Boolean).join(' · ')"></span></span>
                <span class="pill bad" x-show="m.requires_prescription" x-text="$store.i.t('store.rx')"></span>
              </button>
            </template>
          </div>
          <small x-text="$store.i.t('inv.ask_admin')"></small>
        </div>
        <div class="opt on" x-show="medicine" x-cloak>
          <span class="grow"><strong x-text="medicine ? medicine.name : ''"></strong> <span class="muted" x-text="medicine ? [medicine.strength, medicine.form].filter(Boolean).join(' · ') : ''"></span></span>
          <button type="button" class="icon-btn" x-on:click="medicine = null" x-bind:aria-label="$store.i.t('common.remove')"><svg class="ico sm"><use href="#i-x"/></svg></button>
        </div>
        <div class="grid cols-2">
          <label class="field"><span x-text="$store.i.t('inv.price')"></span><input type="text" inputmode="decimal" x-model="price" placeholder="0.00"></label>
          <label class="field"><span x-text="$store.i.t('inv.moq')"></span><input type="number" min="1" x-model="moq"></label>
        </div>
      </div>
      <div class="df"><button type="submit" class="btn pri block" x-bind:disabled="saving" x-text="$store.i.t('common.save')"></button></div>
    </form>
  </div>

  {{-- add batch --}}
  <div class="scrim" x-show="batch.listing_id" x-cloak x-on:click.self="batch.listing_id = null" x-on:keydown.escape.window="if (!$store.app.ask) { batch.listing_id = null }">
    <form class="drawer" role="dialog" aria-modal="true" aria-labelledby="ab-title" x-on:submit.prevent="addBatch()">
      <div class="dh"><h3 id="ab-title" x-text="$store.i.t('inv.add_batch') + (batchListing ? ' · ' + batchListing.name : '')"></h3><span class="sp"></span>
        <button type="button" class="icon-btn" x-on:click="batch.listing_id = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button></div>
      <div class="db">
        <label class="field"><span x-text="$store.i.t('inv.batch')"></span><input type="text" x-model="batch.batch_no" autocomplete="off"></label>
        <label class="field"><span x-text="$store.i.t('inv.expiry')"></span><input type="date" x-model="batch.expiry"></label>
        <label class="field"><span x-text="$store.i.t('inv.qty')"></span><input type="number" min="1" inputmode="numeric" x-model="batch.qty"></label>
      </div>
      <div class="df"><button type="submit" class="btn pri block" x-bind:disabled="saving" x-text="$store.i.t('common.save')"></button></div>
    </form>
  </div>
</div>
