{{-- customer: prescriptions I have sent (shown only when the feature is on and there are some) --}}
<template x-if="$store.app.rx === 'customer' && $store.app.rxRows.length">
  <section class="panel stack" style="margin-bottom:16px">
    <h3 x-text="$store.i.t('rx.mine')"></h3>
    <div class="tbl-wrap">
      <table class="tbl stack-sm">
        <thead><tr><th x-text="$store.i.t('inv.medicine')"></th><th x-text="$store.i.t('orders.seller')"></th><th class="num" x-text="$store.i.t('orders.qty')"></th><th x-text="$store.i.t('orders.status')"></th><th></th></tr></thead>
        <tbody>
          <template x-for="r in $store.app.rxRows" x-bind:key="r.id">
            <tr>
              <td x-text="r.medicine_name + (r.strength ? ' ' + r.strength : '')"></td>
              <td x-text="r.seller_name"></td>
              <td class="num" x-text="r.requested_qty"></td>
              <td><span class="pill" x-bind:class="'rx-' + r.status" x-text="$store.i.t('rx.st_' + r.status)"></span></td>
              <td class="num"><button type="button" class="btn sm" x-on:click="rxOpenDoc(r)" x-text="$store.i.t('rx.view')"></button></td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
    <p class="muted small" x-text="$store.i.t('rx.not_yet_buy')"></p>
  </section>
</template>
