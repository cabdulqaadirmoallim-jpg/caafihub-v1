import { useEffect, useState } from 'react';
import CH from 'virtual:ch-core';
import { AppShell, Pending } from '../components/AppShell';
import { useSession } from '../lib/session';
import { useI18n } from '../lib/i18n';
import { money } from '../lib/money';

type Row = {id:number;my_role:'buyer'|'seller';status:string;buyer_name:string;seller_name:string;total_cents:number;created_at:string};
type Detail = Row & {buyer_org_id:number;seller_org_id:number;payment_method:string;paid_at?:string;due_date?:string;delivery_address?:string;delivery_phone?:string;driver_name?:string;driver_phone?:string;events?:{kind:string;created_at:string}[];items:{name:string;batch_no:string;expiry_date:string;qty:number;unit_price_cents:number}[]};
const statuses=['placed','confirmed','shipped','delivered','cancelled'];
export function OrdersPage(){
 const {me}=useSession();
 const allowed=me.user.role!=='admin' && !!me.org && !!(me.capabilities?.can_buy||me.capabilities?.can_sell);
 return <AppShell>{!allowed?null:me.org?.status!=='verified'?<Pending/>:<Orders/>}</AppShell>;
}
function Orders(){
 const {t,err}=useI18n();
 const [rows,setRows]=useState<Row[]>([]);
 const [status,setStatus]=useState('');
 const [role,setRole]=useState('');
 const [loading,setLoading]=useState(true);
 const [error,setError]=useState('');
 const [detail,setDetail]=useState<Detail|null>(null);
 const [busy,setBusy]=useState(false);
 useEffect(()=>{let active=true;CH.api<Row[]>('GET','/orders').then(r=>{if(active)setRows(r)}).catch(e=>{if(active)setError(err(e instanceof Error?e.message:e))}).finally(()=>{if(active)setLoading(false)});return()=>{active=false}},[err]);
 async function open(id:number){setBusy(true);setError('');setDetail(null);try{setDetail(await CH.api<Detail>('GET','/orders/'+id))}catch(e){setError(err(e instanceof Error?e.message:e))}finally{setBusy(false)}}
 return <section className="space-y-4">
 <h1 className="text-2xl font-bold">{t('orders.all')}</h1>
 <div className="flex flex-wrap gap-3">
 <select aria-label={t('orders.status')} value={status} onChange={e=>setStatus(e.target.value)} className="rounded-lg border p-2"><option value="">{t('orders.any_status')}</option>{statuses.map(s=><option key={s} value={s}>{t('status.'+s)}</option>)}</select>
 <select aria-label={t('orders.all')} value={role} onChange={e=>setRole(e.target.value)} className="rounded-lg border p-2"><option value="">{t('orders.all')}</option><option value="buyer">{t('orders.buying')}</option><option value="seller">{t('orders.selling')}</option></select>
 </div>
 {error&&<p role="alert" className="text-red-700">{error}</p>}
 {loading?<p role="status">{t('common.loading')}</p>:<ul className="space-y-2">{rows.filter(r=>(!status||r.status===status)&&(!role||r.my_role===role)).map(r=><li key={r.id}><button disabled={busy} onClick={()=>void open(r.id)} className="w-full rounded-xl border p-4 text-left"><strong>#{r.id}</strong> · {r.my_role==='buyer'?r.seller_name:r.buyer_name} · {t('status.'+r.status)} · {money(r.total_cents)}</button></li>)}</ul>}
 {!loading&&!error&&!rows.filter(r=>(!status||r.status===status)&&(!role||r.my_role===role)).length&&<p>{t('orders.empty')}</p>}
 {detail&&<section aria-label={t('orders.order')+' #'+detail.id} className="space-y-3 rounded-xl border p-4">
 <header className="flex justify-between"><h2 className="font-bold">{t('orders.order')} #{detail.id}</h2><button onClick={()=>setDetail(null)}>{t('common.close')}</button></header>
 <p>{t('status.'+detail.status)}</p>
 <ol>{detail.events?.map((e,i)=><li key={i}>{t('status.'+e.kind)} · {e.created_at}</li>)}</ol>
 <p>{t('orders.buyer')}: {detail.buyer_name}</p><p>{t('orders.seller')}: {detail.seller_name}</p>
 <p>{t('cart.pay')}: {t('pay.'+detail.payment_method)}</p>
 {detail.due_date&&<p>{t('orders.due')}: {detail.due_date} {detail.paid_at?t('orders.paid'):''}</p>}
 {detail.delivery_address&&<p>{t('cart.address')}: {detail.delivery_address}</p>}
 {detail.delivery_phone&&<p>{t('cart.phone')}: {detail.delivery_phone}</p>}
 {detail.driver_name&&<p>{t('track.driver')}: {detail.driver_name} · {detail.driver_phone}</p>}
 <ul>{detail.items.map((item,i)=><li key={i}>{item.name} · {item.batch_no} · {item.expiry_date} · {item.qty} × {money(item.unit_price_cents)}</li>)}</ul><strong>{t('cart.total')}: {money(detail.total_cents)}</strong>
 </section>}
 </section>
}
