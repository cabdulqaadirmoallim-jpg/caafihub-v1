{{-- Super Admin: which staff of a pharmacy / clinic may review prescriptions --}}
<div x-data="adminPharmacists()" x-on:ch-pharmacists.window="show($event.detail)">
  <div class="scrim" x-show="org" x-cloak x-on:click.self="org = null" x-on:keydown.escape.window="if (!$store.app.ask) { org = null }">
    <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="rx-ph-title">
      <template x-if="org">
        <div style="display:contents">
          <div class="dh">
            <h3 id="rx-ph-title" x-text="$store.i.t('rx.pharmacists') + ' · ' + org.name"></h3><span class="sp"></span>
            <button type="button" class="icon-btn" x-on:click="org = null" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
          </div>
          <div class="db stack">
            <p class="muted" x-text="$store.i.t('rx.ph_how')"></p>
            <p class="alert err" role="alert" x-show="err" x-text="err"></p>
            <p class="muted" x-show="!data && !err" x-text="$store.i.t('common.loading')"></p>
            <template x-if="data">
              <div class="stack">
                <p class="alert info" x-show="!data.enabled" x-text="$store.i.t('rx.ph_off')"></p>
                <p class="alert info" x-show="data.enabled && !data.eligible" x-text="$store.i.t('rx.ph_not_eligible')"></p>
                <template x-for="u in data.staff" x-bind:key="u.id">
                  <div class="panel stack">
                    <div class="row between">
                      <div><b x-text="u.name"></b><div class="muted small" x-text="u.email + ' · ' + (u.role === 'owner' ? $store.i.t('rx.owner') : $store.i.t('rx.staff'))"></div></div>
                      <span class="pill" x-bind:class="u.authorized ? 'ok' : ''" x-text="u.authorized ? $store.i.t('rx.ph_yes', { until: u.valid_until }) : $store.i.t('rx.ph_no')"></span>
                    </div>
                    <div class="row wrap" x-show="data.enabled && data.eligible && form.uid !== u.id">
                      <button type="button" class="btn sm pri" x-on:click="start(u)" x-text="u.authorized ? $store.i.t('rx.renew') : $store.i.t('rx.grant')"></button>
                      <button type="button" class="btn sm danger" x-show="u.authorized" x-bind:disabled="busy" x-on:click="revoke(u)" x-text="$store.i.t('rx.revoke')"></button>
                    </div>
                    <form class="stack" x-show="form.uid === u.id" x-on:submit.prevent="grant()" novalidate>
                      <label class="field"><span x-text="$store.i.t('rx.license')"></span><input type="text" maxlength="160" x-model="form.license" autocomplete="off"></label>
                      <label class="field"><span x-text="$store.i.t('rx.until')"></span><input type="date" x-model="form.until" x-bind:min="today"></label>
                      <div class="row"><button type="submit" class="btn pri sm" x-bind:disabled="busy" x-text="$store.i.t('common.save')"></button>
                        <button type="button" class="btn ghost sm" x-on:click="form.uid = null" x-text="$store.i.t('common.cancel')"></button></div>
                    </form>
                  </div>
                </template>
              </div>
            </template>
          </div>
        </div>
      </template>
    </aside>
  </div>
</div>
