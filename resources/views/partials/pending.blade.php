<section class="panel stack center" style="max-width:560px;margin:24px auto;justify-items:center">
  <svg class="ico xl" style="margin:0 auto"><use x-bind:href="$store.app.org.status === 'suspended' ? '#i-lock' : '#i-clock'"/></svg>
  <h2 x-text="$store.i.t('pending.' + $store.app.org.status)"></h2>
  <p class="muted" x-text="$store.i.t('pending.' + $store.app.org.status + '_d')"></p>
  <dl class="facts" style="text-align:left">
    <div><dt x-text="$store.i.t('f.org_name')"></dt><dd x-text="$store.app.org.name"></dd></div>
    <div><dt x-text="$store.i.t('f.type')"></dt><dd x-text="$store.app.orgLabel"></dd></div>
    <div><dt x-text="$store.i.t('f.license')"></dt><dd x-text="$store.app.org.license_no || '—'"></dd></div>
  </dl>
  <button type="button" class="btn pri" x-on:click="refreshMe()" x-text="$store.i.t('pending.refresh')"></button>
</section>
