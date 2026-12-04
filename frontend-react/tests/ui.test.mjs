import test from 'node:test';
import assert from 'node:assert/strict';
import {createElement} from 'react';
import {renderToStaticMarkup} from 'react-dom/server';
import {Button,Panel,Notice} from '../.test-build/ui.js';
test('button defaults to non-submit and renders its label',()=>{
 const html=renderToStaticMarkup(createElement(Button,null,'Sii wad'));
 assert.match(html,/<button[^>]*type="button"/);
 assert.match(html,/Sii wad/);
});
test('button preserves disabled and explicit submit semantics',()=>{
 const html=renderToStaticMarkup(createElement(Button,{disabled:true,type:'submit'},'Save'));
 assert.match(html,/disabled=""/);assert.match(html,/type="submit"/);
});
test('button preserves accessible name and escapes untrusted text',()=>{
 const html=renderToStaticMarkup(createElement(Button,{'aria-label':'Continue'},'<script>'));
 assert.match(html,/aria-label="Continue"/);assert.match(html,/&lt;script&gt;/);assert.doesNotMatch(html,/<script>/);
});
test('panel uses semantic section and renders children',()=>{
 assert.match(renderToStaticMarkup(createElement(Panel,null,'Content')), /^<section[^>]*>Content<\/section>$/);
});
test('notice renders visible warning text',()=>{
 assert.match(renderToStaticMarkup(createElement(Notice,null,'Important')), /^<p[^>]*>Important<\/p>$/);
});
