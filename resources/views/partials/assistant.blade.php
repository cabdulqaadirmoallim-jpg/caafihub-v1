{{-- Chat helper for customers, pharmacies and clinics. Answers from the user's own CaafiHub data; no external AI. --}}
<template x-if="$store.app.me && $store.app.verified && $store.app.org && ($store.app.org.org_type === 'customer' || $store.app.org.org_type === 'retailer')">
  <div class="bot" x-data="assistant()" x-on:keydown.escape.window="if (open && !$store.app.ask) open = false">
    <button type="button" class="bot-fab" x-on:click="toggle()" x-bind:aria-expanded="open ? 'true' : 'false'" aria-controls="bot-panel"
            x-bind:aria-label="open ? $store.i.t('common.close') : $store.i.t('bot.title')">
      <svg class="ico lg" x-show="!open"><use href="#i-chat"/></svg><svg class="ico lg" x-show="open" x-cloak><use href="#i-x"/></svg>
      <span class="bot-fab-l" x-show="!open" x-text="$store.i.t('bot.fab')"></span>
    </button>
    <section id="bot-panel" class="bot-panel" x-show="open" x-cloak role="dialog" aria-modal="false" aria-labelledby="bot-title">
      <header class="bot-h">
        <span class="bot-av"><svg class="ico"><use href="#i-chat"/></svg></span>
        <div class="grow"><b id="bot-title" x-text="$store.i.t('bot.title')"></b><div class="tiny" x-text="$store.i.t('bot.sub')"></div></div>
        <button type="button" class="icon-btn" x-on:click="open = false" x-bind:aria-label="$store.i.t('common.close')"><svg class="ico"><use href="#i-x"/></svg></button>
      </header>
      <div class="bot-log" x-ref="log" aria-live="polite">
        <template x-for="m in msgs" x-bind:key="m.id">
          <div class="bot-msg" x-bind:class="m.from">
            <p x-text="m.text"></p>
            <template x-if="m.items && m.items.length">
              <ul class="bot-items">
                <template x-for="(it, n) in m.items" x-bind:key="n">
                  <li x-bind:class="{ bad: it.bad }"><div class="grow"><b x-text="it.title"></b><small x-text="it.sub"></small>
                    <small class="note" x-show="it.note" x-text="it.note"></small></div><strong x-text="it.right"></strong></li>
                </template>
              </ul>
            </template>
            <template x-if="m.actions && m.actions.length">
              <div class="bot-acts">
                <template x-for="(a, n) in m.actions" x-bind:key="n">
                  <button type="button" class="btn sm" x-bind:class="n === 0 ? 'pri' : ''" x-on:click="act(a)" x-text="a.label"></button>
                </template>
              </div>
            </template>
            <template x-if="m.chips">
              <div class="bot-chips">
                <template x-for="c in chips" x-bind:key="c">
                  <button type="button" class="chip" x-on:click="chip(c)" x-bind:disabled="busy" x-text="$store.i.t('bot.chip_' + c)"></button>
                </template>
              </div>
            </template>
          </div>
        </template>
        <div class="bot-msg bot typing" x-show="busy" x-cloak><p><span></span><span></span><span></span></p></div>
      </div>
      <form class="bot-f" x-on:submit.prevent="send()">
        <input type="text" x-ref="input" x-model="input" maxlength="300" autocomplete="off" x-bind:placeholder="$store.i.t('bot.ph')" x-bind:aria-label="$store.i.t('bot.ph')">
        <button type="submit" class="btn pri" x-bind:disabled="busy || !input.trim()" x-bind:aria-label="$store.i.t('bot.send')"><svg class="ico"><use href="#i-arrow"/></svg></button>
      </form>
      <p class="bot-note" x-text="$store.i.t('bot.privacy')"></p>
    </section>
  </div>
</template>
