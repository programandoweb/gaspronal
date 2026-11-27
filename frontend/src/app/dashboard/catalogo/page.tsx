"use client";

import Link from "next/link";
import dynamic from "next/dynamic";
import { useEffect, useState } from "react";
import {
  FiBox,
  FiChevronLeft,
  FiChevronRight,
  FiEdit2,
  FiExternalLink,
  FiPlus,
  FiMenu,
  FiSearch,
  FiTag,
  FiTrash2,
  FiX,
} from "react-icons/fi";

const ProductOrderPanel = dynamic(() => import("./ProductOrderPanel"));

type Category = { id:number; name:string; slug:string };
type Item = {
  id:number;
  type:"product"|"service";
  name:string;
  slug:string;
  reference?:string|null;
  status:string;
  public_url:string;
  category?:Category|null;
};

type PaginationMeta = {
  current_page:number;
  last_page:number;
  per_page:number;
  total:number;
  from:number|null;
  to:number|null;
};

const statusLabel:Record<string,string>={
  draft:"Borrador",
  published:"Publicado",
  archived:"Archivado",
};

export default function CatalogPage(){
  const [items,setItems]=useState<Item[]>([]);
  const [search,setSearch]=useState("");
  const [appliedSearch,setAppliedSearch]=useState("");
  const [page,setPage]=useState(1);
  const [perPage,setPerPage]=useState(10);
  const [meta,setMeta]=useState<PaginationMeta>({
    current_page:1,last_page:1,per_page:10,total:0,from:null,to:null,
  });
  const [loading,setLoading]=useState(true);
  const [message,setMessage]=useState("");
  const [isRoot,setIsRoot]=useState(false);
  const [canOrder,setCanOrder]=useState(false);
  const [orderOpen,setOrderOpen]=useState(false);
  const [resetOpen,setResetOpen]=useState(false);
  const [resetConfirmation,setResetConfirmation]=useState("");
  const [resetting,setResetting]=useState(false);


  async function load(targetPage=page){
    setLoading(true);
    setMessage("");

    const params=new URLSearchParams({
      page:String(targetPage),
      per_page:String(perPage),
      type:"product",
    });
    if(appliedSearch.trim())params.set("search",appliedSearch.trim());

    const response=await fetch(`/api/admin/catalog/items?${params.toString()}`,{cache:"no-store"});
    const json=await response.json().catch(()=>({}));
    setLoading(false);

    if(!response.ok){
      setMessage(json.message??"No fue posible cargar el catálogo.");
      return;
    }

    setItems(json.data??[]);
    setMeta({
      current_page:Number(json.current_page??targetPage),
      last_page:Number(json.last_page??1),
      per_page:Number(json.per_page??perPage),
      total:Number(json.total??0),
      from:json.from??null,
      to:json.to??null,
    });
    setPage(Number(json.current_page??targetPage));
  }

  useEffect(()=>{void load(1);},[appliedSearch,perPage]);
  useEffect(()=>{
    let mounted=true;
    fetch("/api/admin/auth/me",{cache:"no-store"})
      .then(async response=>response.ok?response.json():null)
      .then(payload=>{
        if(!mounted)return;
        const root=Array.isArray(payload?.data?.roles)&&payload.data.roles.includes("root");
        setIsRoot(root);
        setCanOrder(root||(Array.isArray(payload?.data?.permissions)&&payload.data.permissions.includes("catalog.manage")));
      })
      .catch(()=>{if(mounted)setIsRoot(false);});
    return()=>{mounted=false;};
  },[]);

  async function resetAllProductImages(){
    if(resetConfirmation!=="BORRAR FOTOS"||resetting)return;
    setResetting(true);
    const response=await fetch("/api/admin/catalog/items/reset-original-images",{
      method:"POST",
      headers:{"Content-Type":"application/json"},
      body:JSON.stringify({confirmation:resetConfirmation}),
    }).catch(()=>null);
    const data=await response?.json().catch(()=>({}));
    setResetting(false);
    if(!response?.ok){
      setMessage(data?.message??"No fue posible reiniciar las imágenes.");
      return;
    }
    setResetOpen(false);
    setResetConfirmation("");
    await load(1);
    setMessage("Se reinició la investigación de Jorge a 0 / "+data.total_items+". La recuperación comenzará en el siguiente ciclo programado.");
  }


  function submitSearch(e:React.FormEvent){
    e.preventDefault();
    setAppliedSearch(search.trim());
  }

  function clearSearch(){
    setSearch("");
    setAppliedSearch("");
  }

  async function remove(id:number){
    if(!confirm("¿Eliminar este elemento?"))return;

    const response=await fetch(`/api/admin/catalog/items/${id}`,{method:"DELETE"});
    if(!response.ok){
      const json=await response.json().catch(()=>({}));
      setMessage(json.message??"No fue posible eliminar el elemento.");
      return;
    }

    const targetPage=items.length===1&&page>1?page-1:page;
    await load(targetPage);
  }

  function goToPage(nextPage:number){
    if(nextPage<1||nextPage>meta.last_page||nextPage===page)return;
    void load(nextPage);
  }

  const pageNumbers=Array.from(
    {length:Math.min(5,meta.last_page)},
    (_,index)=>{
      if(meta.last_page<=5)return index+1;
      const start=Math.min(Math.max(page-2,1),meta.last_page-4);
      return start+index;
    }
  );

  return <div className="w-full max-w-none space-y-6">
    {resetOpen&&<div className="fixed inset-0 z-[200] flex items-center justify-center bg-slate-950/60 p-4" onMouseDown={e=>{if(e.target===e.currentTarget&&!resetting)setResetOpen(false);}}>
      <section role="dialog" aria-modal="true" aria-labelledby="reset-product-images-title" className="w-full max-w-lg rounded-2xl bg-white p-6 text-slate-900 shadow-2xl">
        <h2 id="reset-product-images-title" className="text-xl font-bold text-red-700">Borrar todas las fotos de productos</h2>
        <p className="mt-3 text-sm leading-6">Esta operación quitará todas las imágenes principales y galerías de los productos, reiniciará el progreso de Jorge a 0 y reanudará la búsqueda de fotografías originales en la web oficial. No modifica nombres, precios ni especificaciones.</p>
        <label className="mt-5 block text-sm font-semibold" htmlFor="catalog-reset-confirm">Escribe BORRAR FOTOS para confirmar</label>
        <input id="catalog-reset-confirm" value={resetConfirmation} onChange={e=>setResetConfirmation(e.target.value)} autoComplete="off" className="mt-2 min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm focus:border-red-600 focus:outline-none"/>
        <div className="mt-6 flex flex-wrap justify-end gap-3">
          <button type="button" onClick={()=>setResetOpen(false)} disabled={resetting} className="min-h-11 rounded-xl border border-slate-300 px-5 text-sm font-semibold">Cancelar</button>
          <button type="button" onClick={()=>void resetAllProductImages()} disabled={resetConfirmation!=="BORRAR FOTOS"||resetting} className="min-h-11 rounded-xl bg-red-700 px-5 text-sm font-semibold text-white disabled:opacity-50">{resetting?"Procesando…":"Confirmar limpieza"}</button>
        </div>
      </section>
    </div>}

    <header className="flex flex-col gap-4 border-b border-[var(--border)] pb-5 lg:flex-row lg:items-start lg:justify-between">
      <div>
        <span className="text-xs font-bold uppercase tracking-[0.18em] text-[var(--brand)]">CRM / CMS</span>
        <h1 className="mt-2 flex items-center gap-3 text-3xl font-bold">
          <FiBox className="text-[var(--brand)]" aria-hidden="true"/>
          Productos
        </h1>
        <p className="mt-2 text-sm text-[var(--muted)]">
          Administra exclusivamente los productos. Los servicios editoriales se gestionan en Gaspro CMS.
        </p>
      </div>

      <div className="flex flex-wrap gap-2 lg:justify-end">
        {isRoot&&<button type="button" onClick={()=>{setResetOpen(true);setResetConfirmation("");}} className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-red-300 bg-white px-4 text-sm font-semibold text-red-700 hover:bg-red-50"><FiTrash2 size={17}/>Borrar todas las fotos</button>}

        {canOrder&&<button type="button" aria-expanded={orderOpen} disabled={orderOpen} onClick={()=>setOrderOpen(true)} className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--surface)] px-4 text-sm font-semibold">
          <FiMenu size={17}/>Ordenar productos
        </button>}
        <Link
          href="/dashboard/catalogo/categorias"
          className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--surface)] px-4 text-sm font-semibold"
        >
          <FiTag size={17}/>Categorías
        </Link>
        <Link
          href="/dashboard/catalogo/nuevo"
          className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-[var(--brand)] px-4 text-sm font-semibold text-white"
        >
          <FiPlus size={17}/>Nuevo producto
        </Link>
      </div>
    </header>

    {orderOpen&&<ProductOrderPanel onClose={()=>setOrderOpen(false)}/>}

    <div className="space-y-3">
      <form onSubmit={submitSearch} className="flex flex-col gap-2 lg:flex-row">
        <div className="relative min-w-0 flex-1">
          <FiSearch className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[var(--muted)]" aria-hidden="true"/>
          <input
            value={search}
            onChange={e=>setSearch(e.target.value)}
            placeholder="Buscar productos por referencia, categoría o nombre..."
            className="min-h-11 w-full rounded-xl border border-[var(--border)] bg-[var(--surface)] pl-10 pr-10 text-sm outline-none transition focus:border-[var(--brand)]"
          />
          {search&&(
            <button
              type="button"
              onClick={clearSearch}
              className="absolute right-2 top-1/2 grid size-8 -translate-y-1/2 place-items-center rounded-lg text-[var(--muted)] hover:bg-[var(--app-bg)] hover:text-[var(--app-fg)]"
              aria-label="Limpiar búsqueda"
              title="Limpiar búsqueda"
            >
              <FiX/>
            </button>
          )}
        </div>

        <button
          type="submit"
          className="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[var(--brand)] px-5 text-sm font-semibold text-white"
        >
          <FiSearch/>Buscar
        </button>
      </form>

      <div className="flex flex-wrap items-center justify-between gap-3">

        <div className="flex flex-wrap items-center gap-3">
          <label className="inline-flex items-center gap-2 text-sm font-medium text-[var(--muted)]">
            Mostrar
            <select
              value={perPage}
              onChange={e=>setPerPage(Number(e.target.value))}
              className="min-h-10 rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 text-sm text-[var(--app-fg)] outline-none focus:border-[var(--brand)]"
              aria-label="Registros por página"
            >
              {[10,20,30,40,50].map(value=><option key={value} value={value}>{value}</option>)}
            </select>
            por página
          </label>

          <p className="text-sm text-[var(--muted)]">
            {meta.total>0
              ? `Mostrando ${meta.from}–${meta.to} de ${meta.total}`
              : "0 registros"}
          </p>
        </div>
      </div>
    </div>

    <section className="overflow-hidden rounded-2xl border border-[var(--border)] bg-[var(--surface)]">
      <div className="overflow-x-auto">
        <table className="w-full min-w-[900px] border-collapse text-left">
          <thead className="border-b border-[var(--border)] bg-[var(--app-bg)]">
            <tr className="text-xs font-bold uppercase tracking-[0.08em] text-[var(--muted)]">
              <th className="px-5 py-4">Nombre</th>
              <th className="px-5 py-4">Referencia</th>
              <th className="px-5 py-4">Categoría</th>
              <th className="px-5 py-4">Estado</th>
              <th className="px-5 py-4 text-right">Acciones</th>
            </tr>
          </thead>

          <tbody className="divide-y divide-[var(--border)]">
            {loading&&(
              <tr>
                <td colSpan={5} className="px-5 py-10 text-center text-sm text-[var(--muted)]">
                  Cargando catálogo…
                </td>
              </tr>
            )}

            {!loading&&items.map(item=>(
              <tr key={item.id} className="transition hover:bg-[var(--app-bg)]">
                <td className="px-5 py-4">
                  <strong className="block text-sm">{item.name}</strong>
                  <span className="mt-1 block max-w-md truncate text-xs text-[var(--muted)]">{item.public_url}</span>
                </td>
                <td className="px-5 py-4 text-sm">{item.reference||"—"}</td>
                <td className="px-5 py-4 text-sm">{item.category?.name??"Sin categoría"}</td>
                <td className="px-5 py-4">
                  <span className="text-sm font-medium">{statusLabel[item.status]??item.status}</span>
                </td>
                <td className="px-5 py-4">
                  <div className="flex justify-end gap-2">
                    <a
                      href={`https://www.gaspronal.com${item.public_url}`}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="grid size-10 place-items-center rounded-xl border border-[var(--border)] transition hover:border-[var(--brand)] hover:text-[var(--brand)]"
                      title="Ver original"
                      aria-label="Ver original"
                    >
                      <FiExternalLink size={16}/>
                    </a>
                    <Link
                      href={`/dashboard/catalogo/${item.id}/editar`}
                      className="grid size-10 place-items-center rounded-xl border border-[var(--border)] transition hover:border-[var(--brand)] hover:text-[var(--brand)]"
                      title="Editar"
                      aria-label="Editar"
                    >
                      <FiEdit2 size={16}/>
                    </Link>
                    <button
                      type="button"
                      onClick={()=>void remove(item.id)}
                      className="grid size-10 place-items-center rounded-xl border border-red-200 text-red-600 transition hover:bg-red-50"
                      title="Eliminar"
                      aria-label="Eliminar"
                    >
                      <FiTrash2 size={16}/>
                    </button>
                  </div>
                </td>
              </tr>
            ))}

            {!loading&&items.length===0&&(
              <tr>
                <td colSpan={6} className="px-5 py-12 text-center text-sm text-[var(--muted)]">
                  No hay productos para esta búsqueda.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      {!loading&&meta.last_page>1&&(
        <div className="flex flex-col gap-3 border-t border-[var(--border)] px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-sm text-[var(--muted)]">
            Página {meta.current_page} de {meta.last_page}
          </p>

          <nav className="flex flex-wrap items-center gap-2" aria-label="Paginación del catálogo">
            <button
              type="button"
              onClick={()=>goToPage(page-1)}
              disabled={page<=1}
              className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-[var(--border)] px-3 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40"
            >
              <FiChevronLeft/>Anterior
            </button>

            {pageNumbers.map(number=>(
              <button
                key={number}
                type="button"
                onClick={()=>goToPage(number)}
                aria-current={number===page?"page":undefined}
                className={`grid size-10 place-items-center rounded-xl border text-sm font-semibold ${
                  number===page
                    ?"border-[var(--brand)] bg-[var(--brand)] text-white"
                    :"border-[var(--border)] bg-[var(--surface)]"
                }`}
              >
                {number}
              </button>
            ))}

            <button
              type="button"
              onClick={()=>goToPage(page+1)}
              disabled={page>=meta.last_page}
              className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-[var(--border)] px-3 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-40"
            >
              Siguiente<FiChevronRight/>
            </button>
          </nav>
        </div>
      )}
    </section>

    {message&&<p className="text-sm font-medium text-red-700">{message}</p>}
  </div>;
}
