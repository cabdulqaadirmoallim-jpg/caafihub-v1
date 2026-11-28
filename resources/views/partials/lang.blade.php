<button type="button" class="btn ghost sm" x-on:click="$store.i.toggle()" x-bind:aria-label="$store.i.t('common.language')">
  <svg class="ico"><use href="#i-globe"/></svg>
  <span x-text="$store.i.lang === 'so' ? 'English' : 'Soomaali'"></span>
</button>
