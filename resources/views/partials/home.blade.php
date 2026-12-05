{{-- Business home: today's work, computed from the same APIs as the other tabs (orders, inventory, credit). --}}
<div class="stack loose" x-data="bizHome()" x-on:ch-orders.window="load()" x-on:ch-stock.window="load()" x-on:ch-credit.window="load()">
  <div class="head"><div>
    <h2 x-text="greet() + ', ' + ($store.app.org ? $store.app.org.name : '')"></h2>
    <p class="muted" x-text="$store.i.t('home.sub')"></p>
  </div></div>

  <p class="center muted" x-show="loading" x-text="$store.i.t('common.loading')"></p>

  <div class="kpis" x-show="!loading" x-cloak>
    <button type="button" class="kpi" x-show="hasTab('sell')" x-on:click="go('orders')"><b x-text="toConfirm.length"></b><span x-text="$store.i.t('home.k_confirm')"></span></button>
    <button type="button" class="kpi" x-show="hasTab('sell')" x-on:click="go('orders')"><b x-text="toSend.length"></b><span x-text="$store.i.t('home.k_send')"></span></button>
    <button type="button" class="kpi" x-show="hasTab('sell')" x-on:click="go('sell')"><b x-text="outOfStock.length"></b><span x-text="$store.i.t('home.k_out')"></span></button>
    <button type="button" class="kpi" x-show="hasTab('sell')" x-on:click="go('sell')"><b x-text="nearExpiry.length"></b><span x-text="$store.i.t('home.k_near')"></span></button>
    <button type="button" class="kpi" x-show="!hasTab('sell')" x-on:click="go('orders')"><b x-text="onTheWay.length"></b><span x-text="$store.i.t('home.k_coming')"></span></button>
    <button type="button" class="kpi" x-bind:class="{ alertk: iOweLate > 0 }" x-on:click="go('credit')"><b class="price" x-text="$store.i.money(iOwe)"></b><span x-text="$store.i.t('home.k_owe')"></span></button>
  </div>

  <section class="panel" x-show="!loading" x-cloak>
    <h3 style="margin-bottom:4px" x-text="$store.i.t('home.todo')"></h3>
    <p class="muted" style="padding:12px 0" x-show="nothingToDo" x-text="$store.i.t('home.nothing')"></p>

    <template x-for="o in toConfirm" x-bind:key="'c' + o.id">
      <div class="task">
        <span class="pill st-placed" x-text="$store.i.t('home.new_order')"></span>
        <div class="grow"><b x-text="'#' + o.id + ' · ' + o.buyer_name"></b><div class="muted small" x-text="$store.i.money(o.total_cents) + ' · ' + $store.i.t('pay.' + o.payment_method)"></div></div>
        <button type="button" class="btn pri sm" x-on:click="go('orders')" x-text="$store.i.t('home.open_orders')"></button>
      </div>
    </template>
    <template x-for="o in toSend" x-bind:key="'s' + o.id">
      <div class="task">
        <span class="pill st-confirmed" x-text="$store.i.t('home.to_send')"></span>
        <div class="grow"><b x-text="'#' + o.id + ' · ' + o.buyer_name"></b><div class="muted small" x-text="$store.i.t('home.to_send_d')"></div></div>
        <button type="button" class="btn pri sm" x-on:click="go('orders')" x-text="$store.i.t('home.open_orders')"></button>
      </div>
    </template>
    <template x-for="g in outOfStock" x-bind:key="'o' + g.listing_id">
      <div class="task">
        <span class="pill bad" x-text="$store.i.t('home.out')"></span>
        <div class="grow"><b x-text="g.name + (g.strength ? ' ' + g.strength : '')"></b><div class="muted small" x-text="$store.i.t('home.out_d')"></div></div>
        <button type="button" class="btn sm" x-on:click="go('sell')" x-text="$store.i.t('inv.add_batch')"></button>
      </div>
    </template>
    <template x-for="x in nearExpiry" x-bind:key="'n' + x.b.batch_id">
      <div class="task">
        <span class="pill warn" x-text="$store.i.t('home.near')"></span>
        <div class="grow"><b x-text="x.g.name + ' · ' + x.b.batch_no"></b><div class="muted small" x-text="$store.i.t('shelf.near', { n: x.days }) + ' · ' + x.b.qty_on_hand"></div></div>
      </div>
    </template>
    <div class="task" x-show="iOweLate > 0">
      <span class="pill bad" x-text="$store.i.t('credit.overdue')"></span>
      <div class="grow"><b x-text="$store.i.t('credit.overdue_buyer', { amount: $store.i.money(iOweLate) })"></b></div>
      <button type="button" class="btn sm" x-on:click="go('credit')" x-text="$store.i.t('tab.credit')"></button>
    </div>
    <template x-for="c in lateBuyers" x-bind:key="'l' + c.id">
      <div class="task">
        <span class="pill bad" x-text="$store.i.t('credit.overdue')"></span>
        <div class="grow"><b x-text="$store.i.t('home.late_buyer', { name: c.other_name, amount: $store.i.money(c.overdue_cents) })"></b></div>
        <button type="button" class="btn sm" x-on:click="go('credit')" x-text="$store.i.t('tab.credit')"></button>
      </div>
    </template>
  </section>
</div>
