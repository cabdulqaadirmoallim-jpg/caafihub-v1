import type { ButtonHTMLAttributes, PropsWithChildren } from 'react';
export function Button({children,className='',type='button',...props}:ButtonHTMLAttributes<HTMLButtonElement>){
 return <button {...props} type={type} className={'rounded-xl bg-teal-700 px-4 py-2.5 font-semibold text-white hover:bg-teal-800 disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 '+className}>{children}</button>;
}
export function Panel({children}:PropsWithChildren){return <section className="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-10">{children}</section>;}
export function Notice({children}:PropsWithChildren){return <p className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">{children}</p>;}
