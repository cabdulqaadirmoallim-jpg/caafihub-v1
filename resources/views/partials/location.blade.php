{{-- Asks a business where it is (city + district). Shown until both are set. --}}
<form class="card stack location-card" x-data="locationForm()" x-on:submit.prevent="save()">
  <div class="row">
    <svg class="ico"><use href="#i-pin"/></svg>
    <div class="grow">
      <strong x-text="$store.i.t('loc.title')"></strong>
      <p class="muted small" x-text="$store.i.t('f.location_help')"></p>
    </div>
  </div>
  <div class="grid cols-2">
    <label class="field"><span x-text="$store.i.t('f.city')"></span><input type="text" maxlength="60" x-model="city" autocomplete="address-level2" x-bind:placeholder="$store.i.t('f.city_ph')"></label>
    <label class="field"><span x-text="$store.i.t('f.district')"></span><input type="text" maxlength="60" x-model="district" autocomplete="address-level3" x-bind:placeholder="$store.i.t('f.district_ph')"></label>
  </div>
  <button type="submit" class="btn primary" x-bind:disabled="saving" x-text="$store.i.t('common.save')"></button>
</form>
