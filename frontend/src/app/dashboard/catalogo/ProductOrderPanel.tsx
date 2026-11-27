"use client";

import { Reorder, useDragControls } from "motion/react";
import { useEffect, useState } from "react";
import { FiMenu, FiSave, FiRefreshCw, FiX } from "react-icons/fi";

type Category = { id: number; name: string };
type Product = { id: number; name: string; reference: string | null; status: string };
const statusLabels: Record<string, string> = {
  published: "Publicado", draft: "Borrador", archived: "Archivado",
};

function SortableProduct({ product, index, disabled, onMove }: {
  product: Product; index: number; disabled: boolean; onMove: (direction: number) => void;
}) {
  const controls = useDragControls();

  return (
    <Reorder.Item
      value={product.id}
      dragListener={false}
      dragControls={controls}
      drag={disabled ? false : "y"}
      className="relative flex min-w-0 items-center gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface)] p-2 sm:p-3"
      whileDrag={{ boxShadow: "0 8px 24px rgba(0,0,0,0.15)", zIndex: 10 }}
    >
      <button
        type="button"
        disabled={disabled}
        onPointerDown={(event) => { if (!disabled) controls.start(event); }}
        onKeyDown={(event) => {
          if (event.key === "ArrowUp" || event.key === "ArrowDown") {
            event.preventDefault();
            onMove(event.key === "ArrowUp" ? -1 : 1);
          }
        }}
        aria-label={`Mover ${product.name}. Usa las flechas arriba y abajo con el teclado.`}
        title="Arrastrar para ordenar"
        className="grid size-11 shrink-0 cursor-grab touch-none place-items-center rounded-lg border border-[var(--border)] text-[var(--brand)] active:cursor-grabbing disabled:opacity-40"
      >
        <FiMenu size={20} aria-hidden="true" />
      </button>
      <span className="w-7 shrink-0 text-center text-sm font-semibold text-[var(--muted)]">{index + 1}</span>
      <div className="min-w-0 flex-1">
        <p className="break-words text-sm font-semibold">{product.name}</p>
        <p className="mt-0.5 text-xs text-[var(--muted)]">
          {[product.reference, statusLabels[product.status] ?? product.status].filter(Boolean).join(" · ")}
        </p>
      </div>
    </Reorder.Item>
  );
}

export default function ProductOrderPanel({ onClose }: { onClose: () => void }) {
  const [categories, setCategories] = useState<Category[]>([]);
  const [category, setCategory] = useState("");
  const [products, setProducts] = useState<Product[]>([]);
  const [ids, setIds] = useState<number[]>([]);
  const [original, setOriginal] = useState<number[]>([]);
  const [loadingCategories, setLoadingCategories] = useState(true);
  const [loading, setLoading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [revision, setRevision] = useState(0);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");
  const dirty = ids.some((id, index) => id !== original[index]);
  const endpoint = `/api/admin/catalog/categories/${category}/product-order`;

  useEffect(() => {
    const controller = new AbortController();
    async function loadCategories() {
      try {
        const result: Category[] = [];
        let page = 1;
        let lastPage = 1;
        do {
          const response = await fetch(`/api/admin/catalog/categories?per_page=50&page=${page}`, { signal: controller.signal, cache: "no-store" });
          if (!response.ok) throw new Error("No fue posible cargar las categorías.");
          const data = await response.json();
          result.push(...data.data);
          lastPage = Number(data.last_page);
          page++;
        } while (page <= lastPage);
        if (!controller.signal.aborted) setCategories(result);
      } catch {
        if (!controller.signal.aborted) setError("No fue posible cargar las categorías. Cierra y vuelve a abrir el panel.");
      } finally {
        if (!controller.signal.aborted) setLoadingCategories(false);
      }
    }
    void loadCategories();
    return () => controller.abort();
  }, []);

  useEffect(() => {
    if (!category) return;
    const controller = new AbortController();
    async function loadProducts() {
      try {
        const response = await fetch(endpoint, { signal: controller.signal, cache: "no-store" });
        const json = await response.json();
        if (!response.ok) throw new Error(json.message ?? "No fue posible cargar los productos.");
        if (controller.signal.aborted) return;
        const data = json.data as Product[];
        const order = data.map((product) => product.id);
        setProducts(data);
        setIds(order);
        setOriginal(order);
      } catch (err) {
        if (!controller.signal.aborted) setError(err instanceof Error ? err.message : "No fue posible cargar los productos.");
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    }
    void loadProducts();
    return () => controller.abort();
  }, [category, endpoint, revision]);

  function prepareLoad() {
    setProducts([]);
    setIds([]);
    setOriginal([]);
    setMessage("");
    setError("");
  }

  function selectCategory(value: string) {
    if (dirty && !window.confirm("¿Descartar los cambios de orden sin guardar?")) return;
    prepareLoad();
    setLoading(Boolean(value));
    setCategory(value);
  }

  async function save() {
    if (!dirty || saving || loading) return;
    setSaving(true);
    setMessage("");
    setError("");
    try {
      const response = await fetch(endpoint, {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ ids }),
      });
      const json = await response.json();
      if (!response.ok) throw new Error(json.message ?? "No fue posible guardar el orden.");
      setOriginal([...ids]);
      setMessage("Orden guardado. Ya se refleja en el catálogo público de esta categoría.");
    } catch (err) {
      setError(err instanceof Error ? err.message : "No fue posible guardar el orden.");
    } finally {
      setSaving(false);
    }
  }

  const byId = new Map(products.map(product => [product.id, product]));

  return (
    <section className="space-y-4 rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 sm:p-5">
      <div className="flex items-center justify-between gap-3">
        <h2 className="text-lg font-bold">Orden de productos por categoría</h2>
        <button type="button" disabled={saving} aria-label="Cerrar orden de productos" onClick={() => {
          if (!dirty || window.confirm("¿Descartar los cambios de orden sin guardar?")) onClose();
        }} className="grid size-11 shrink-0 place-items-center rounded-xl border border-[var(--border)] disabled:opacity-40">
          <FiX size={18} />
        </button>
      </div>
      <p className="text-sm text-[var(--muted)]">
        Selecciona una categoría, arrastra los productos desde el icono de la izquierda y guarda los cambios.
        El orden se aplicará al catálogo público de esa categoría.
      </p>
      <div className="flex flex-wrap items-end gap-3">
        <label className="min-w-0 flex-1 basis-56 space-y-1 text-sm font-medium">
          Categoría
          <select
            value={category}
            disabled={loadingCategories || saving}
            onChange={event => selectCategory(event.target.value)}
            className="block min-h-11 w-full rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3"
          >
            <option value="">{loadingCategories ? "Cargando categorías…" : "Seleccionar categoría"}</option>
            {categories.map(item => <option key={item.id} value={item.id}>{item.name}</option>)}
          </select>
        </label>
        <button type="button" disabled={!category || loading || saving} onClick={() => {
          if (dirty && !window.confirm("¿Descartar los cambios de orden sin guardar?")) return;
          prepareLoad();
          setLoading(true);
          setRevision(value => value + 1);
        }} className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-[var(--border)] px-4 text-sm font-semibold disabled:opacity-40">
          <FiRefreshCw /> Recargar
        </button>
        <button type="button" disabled={!dirty || loading || saving} onClick={() => void save()} className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-[var(--brand)] px-4 text-sm font-semibold text-white disabled:opacity-40">
          <FiSave /> {saving ? "Guardando…" : "Guardar orden"}
        </button>
      </div>
      {message && <p role="status" className="text-sm font-medium text-green-700">{message}</p>}
      {error && <p role="alert" className="text-sm font-medium text-red-700">{error}</p>}
      {dirty && <p className="text-sm font-semibold text-[var(--muted)]">Hay cambios sin guardar.</p>}
      {loading && <p className="text-sm text-[var(--muted)]">Cargando productos…</p>}
      {!loading && category && ids.length === 0 && !error && <p className="text-sm text-[var(--muted)]">No hay productos en esta categoría.</p>}
      {ids.length > 0 && (
        <Reorder.Group axis="y" values={ids} onReorder={next => { if (!saving) setIds(next); }} className="space-y-2">
          {ids.map((id, index) => (
            <SortableProduct key={id} product={byId.get(id)!} index={index} disabled={saving} onMove={direction => {
              const target = index + direction;
              if (target < 0 || target >= ids.length) return;
              setIds(current => {
                const next = [...current];
                [next[index], next[target]] = [next[target], next[index]];
                return next;
              });
            }} />
          ))}
        </Reorder.Group>
      )}
    </section>
  );
}
