import { StrictMode, useState } from 'react';
import { createRoot } from 'react-dom/client';
import './styles.css';
const copy = {
 so:{tag:'Hordhac tijaabo ah',heading:'Suuqa caafimaadka, hal meel.',body:'React frontend-ka cusub waa dhisme socda. Adeegyada hadda jira waxay ku sii shaqeynayaan frontend-kii hore.',roles:['Macaamiil','Farmashiye','Jumladle / Qaybiye','Rug caafimaad','Maamulka'],note:'Gelitaanka, dalabyada iyo lacag bixinta weli kuma xirna hordhacan.'},
 en:{tag:'Development preview',heading:'Healthcare commerce, in one place.',body:'The new React frontend is under construction. Existing services remain on the legacy frontend.',roles:['Customer','Pharmacy','Wholesaler / Distributor','Clinic','Administration'],note:'Authentication, orders and payments are not connected in this preview.'}
};
function App(){
 const [lang,setLang]=useState<'so'|'en'>('so');
 const t=copy[lang];
 function changeLanguage(){const next=lang==='so'?'en':'so';setLang(next);document.documentElement.lang=next;}
 return <main className="mx-auto max-w-5xl px-5 py-8 sm:py-14"><header className="flex items-center justify-between gap-4"><div className="flex items-center gap-3"><span aria-hidden="true" className="grid size-11 place-items-center rounded-xl bg-teal-700 text-2xl font-bold text-white">+</span><span className="text-2xl font-bold">CaafiHub</span></div><button type="button" onClick={changeLanguage} className="rounded-lg border border-teal-700 px-4 py-2 font-semibold text-teal-800">{lang==='so'?'English':'Soomaali'}</button></header><section className="mt-12 rounded-3xl bg-white p-7 shadow-sm sm:p-12"><p className="font-semibold text-teal-700">{t.tag}</p><h1 className="mt-4 max-w-2xl text-4xl font-bold tracking-tight sm:text-5xl">{t.heading}</h1><p className="mt-5 max-w-xl leading-relaxed text-slate-600">{t.body}</p><ul className="mt-8 grid gap-3 sm:grid-cols-2">{t.roles.map(role=><li key={role} className="rounded-xl border border-slate-200 p-4 font-medium">{role}</li>)}</ul><p className="mt-8 rounded-xl bg-amber-50 p-4 text-sm text-amber-900">{t.note}</p></section></main>;
}
createRoot(document.getElementById('root')!).render(<StrictMode><App/></StrictMode>);
