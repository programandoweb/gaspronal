import SocialLinks from "@/components/public/SocialLinks";
import ContactForm from "@/components/public/ContactForm";
import InstagramFeed from "@/components/public/InstagramFeed";
import { getInstagramFeed } from "@/lib/instagram-feed";
import type { Metadata } from "next";
import Image from "next/image";
import Link from "next/link";
import ProductUseCasesCarousel, { type UseCaseProduct } from "@/components/public/ProductUseCasesCarousel";
import HomeHeroVariants, { type FullHeroSlide } from "@/components/public/HomeHeroVariants";
import HomeCategoryCard from "@/components/public/HomeCategoryCard";
import LocationWhatsAppModal from "@/components/public/LocationWhatsAppModal";
import PublicHeader from "@/components/public/PublicHeader";
import {
  GASPRONAL_MEDELLIN_LOCATIONS,
  GASPRONAL_MEDELLIN_MAP_EMBED_SRC,
  GASPRONAL_MEDELLIN_MAP_HREF,
  GASPRONAL_WHATSAPP_HREF,
} from "@/lib/public-contact";
import {
  ArrowRight,
  Building2,
  Check,
  ChefHat,
  Flame,
  Gauge,
  Hammer,
  Settings,
  Wrench,
  Wind,
} from "lucide-react";

const whatsappHref = GASPRONAL_WHATSAPP_HREF;

const backendUrl = process.env.LARAVEL_API_URL ?? "http://127.0.0.1:8000";
const publicBackendUrl = (
  process.env.PUBLIC_BACKEND_URL ?? "https://backend.gaspronal.programandoweb.net"
).replace(/\/$/, "");
const homeOpenGraphImage = `${publicBackendUrl}/programandoweb/opengraph/home-opengraph.jpg`;

export const metadata: Metadata = {
  title: "Gaspronal | Equipos industriales y soluciones a gas",
  description:
    "Fabricación de equipos industriales en acero inoxidable, redes de gas, extracción industrial, mantenimiento y soluciones especiales a medida.",
  openGraph: {
    title: "Gaspronal | Equipos industriales y soluciones a gas",
    description:
      "Fabricación, instalación y servicio técnico para cocinas profesionales, industria de alimentos, redes de gas y extracción.",
    url: "https://gaspronal.programandoweb.net/",
    siteName: "Gaspronal",
    locale: "es_CO",
    type: "website",
    images: [
      {
        url: homeOpenGraphImage,
        width: 1200,
        height: 630,
        alt: "Fabricación industrial en acero inoxidable Gaspronal",
        type: "image/jpeg",
      },
    ],
  },
  twitter: {
    card: "summary_large_image",
    title: "Gaspronal | Equipos industriales y soluciones a gas",
    description:
      "Fabricación, instalación y servicio técnico para cocinas profesionales, industria de alimentos, redes de gas y extracción.",
    images: [homeOpenGraphImage],
  },
};

async function getManagedHeroes(): Promise<{ slides: Record<number, FullHeroSlide[]>; activeOption: number }> {
  try {
    const response = await fetch(`${backendUrl}/api/v1/heroes/public?section=home.hero`, {
      cache: "no-store",
      headers: { Accept: "application/json" },
    });

    if (!response.ok) return { slides: {}, activeOption: 1 };

    const payload = await response.json();
    const result: Record<number, FullHeroSlide[]> = {};

    for (const [option, slides] of Object.entries(payload.data ?? {})) {
      result[Number(option)] = (slides as Array<Record<string, unknown>>).map((slide) => {
        const rawUrl = String(slide.image_url ?? "");
        const src = rawUrl.startsWith("/") ? publicBackendUrl + rawUrl : rawUrl;
        const cards = Array.isArray(slide.cards)
          ? slide.cards.map((card) => {
              const item = card as { title?: string; text?: string };
              return [String(item.title ?? ""), String(item.text ?? "")] as [string, string];
            })
          : [];

        return {
          src,
          position: String(slide.background_position ?? "center"),
          eyebrow: String(slide.eyebrow ?? ""),
          title: String(slide.title ?? ""),
          accent: String(slide.accent ?? ""),
          description: String(slide.description ?? ""),
          primaryLabel: String(slide.primary_label ?? ""),
          primaryHref: String(slide.primary_href ?? "#"),
          secondaryLabel: String(slide.secondary_label ?? ""),
          secondaryHref: String(slide.secondary_href ?? "#"),
          cards,
          intervalMs: Number(slide.interval_ms ?? 3000),
        };
      });
    }

    const selected = Number(payload.active_option ?? 1);
    return { slides: result, activeOption: Number.isInteger(selected) && selected >= 1 && selected <= 5 ? selected : 1 };
  } catch {
    return { slides: {}, activeOption: 1 };
  }
}

type ManagedBlock = { block_key: string; content: Record<string, string> };
async function getManagedBlocks(): Promise<Record<string, Record<string, string>>> {
  try {
    const response = await fetch(`${backendUrl}/api/v1/page-blocks/public?page=home`, { cache: "no-store" });
    if (!response.ok) return {};
    const json = await response.json();
    return Object.fromEntries((json.data as ManagedBlock[] ?? []).map(block => [block.block_key, block.content]));
  } catch { return {}; }
}

type HomeCategory = { id: number; name: string; slug: string; description: string | null; image_url: string | null };

async function getHomeCategories(): Promise<HomeCategory[]> {
  try {
    const response = await fetch(`${backendUrl}/api/v1/catalog/public/home-category-images`, {
      cache: "no-store",
      headers: { Accept: "application/json" },
    });
    if (!response.ok) return [];
    const payload = await response.json();
    return (Array.isArray(payload.data) ? payload.data : []).map((category: HomeCategory) => ({
      ...category,
      image_url: category.image_url?.startsWith("/api/catalog-media/") || category.image_url?.startsWith("/api/category-media/")
        ? category.image_url
        : category.image_url?.startsWith("/")
          ? publicBackendUrl + category.image_url
          : category.image_url,
    }));
  } catch {
    return [];
  }
}

async function getUseCases(): Promise<UseCaseProduct[]> {
  try {
    const response = await fetch(`${backendUrl}/api/v1/catalog/public/use-cases`, {
      cache: "no-store",
      headers: { Accept: "application/json" },
    });

    if (!response.ok) return [];

    const payload = await response.json();
    return payload.data ?? [];
  } catch {
    return [];
  }
}


type LatestGasproNota = {
  id: number;
  slug: string;
  title: string;
  excerpt?: string | null;
  featured_image?: string | null;
  og_image?: string | null;
  published_at?: string | null;
};

async function getLatestGasproNota(): Promise<LatestGasproNota | null> {
  try {
    const response = await fetch(`${backendUrl}/api/v1/content/public/posts?per_page=1`, {
      cache: "no-store",
      headers: { Accept: "application/json" },
    });
    if (!response.ok) return null;
    const payload = await response.json();
    const item = Array.isArray(payload.data) ? payload.data[0] : null;
    return item?.slug && item?.title ? item as LatestGasproNota : null;
  } catch {
    return null;
  }
}

function plainExcerpt(value: string | null | undefined): string {
  return (value ?? "").replace(/<[^>]*>/g, " ").replace(/\\s+/g, " ").trim().slice(0, 220);
}

const services = [
  {
    icon: Hammer,
    title: "Fabricación industrial",
    href: "/2019/servicios/fabricacion-de-equipos-industriales",
    description:
      "Equipos en acero inoxidable diseñados para restaurantes, panaderías, comidas rápidas y procesos de alimentos.",
  },
  {
    icon: Flame,
    title: "Redes de gas",
    href: "/2019/servicios/instalacion-de-redes-de-gas-propano-y-natural",
    description:
      "Instalación de redes de gas propano y natural para aplicaciones comerciales, industriales y residenciales.",
  },
  {
    icon: Wind,
    title: "Extracción industrial",
    href: "/2019/servicios/sistemas-de-extraccion-industrial",
    description:
      "Montaje de sistemas de extracción para cocinas y espacios que exigen evacuación eficiente de humos.",
  },
  {
    icon: Wrench,
    title: "Servicio técnico",
    href: "/2019/servicios/instalacion-reparacion-y-mantenimiento-de-equipos-a-gas-domesticos-e-industriales",
    description:
      "Mantenimiento, reparación e instalación de equipos a gas domésticos e industriales.",
  },
];

const advantages = [
  "Desarrollo de equipos especiales a medida",
  "Acero inoxidable para aplicaciones de alimentos",
  "Soluciones para gas natural y propano",
  "Asesoría técnica desde la necesidad hasta la operación",
];

export default async function HomePage() {
  const [useCases, managedHeroes, blocks, categories, latestNota, instagramPosts] = await Promise.all([getUseCases(), getManagedHeroes(), getManagedBlocks(), getHomeCategories(), getLatestGasproNota(), getInstagramFeed()]);
  const heroOption = managedHeroes.activeOption;
  return (
    <main className="min-h-screen overflow-hidden bg-white text-[var(--foreground)]">
      <div className="bg-[var(--brand)] text-white">
        <div className="mx-auto flex min-h-9 max-w-[1440px] items-center justify-center px-4 text-center text-[11px] font-semibold tracking-[0.12em] sm:text-xs">
          FABRICACIÓN · SERVICIO TÉCNICO · GAS · EXTRACCIÓN INDUSTRIAL
        </div>
      </div>

      <PublicHeader whatsappHref={whatsappHref} />

      <HomeHeroVariants option={heroOption} publicBackendUrl={publicBackendUrl} managedSlides={managedHeroes.slides} />

      <section className="border-b border-slate-200 bg-white">
        <div className="mx-auto grid max-w-[1440px] grid-cols-2 divide-x divide-y divide-slate-200 border-x border-slate-200 sm:grid-cols-4 sm:divide-y-0">
          {[
            ["Fabricación", "Equipos industriales", "/2019/servicios/fabricacion-de-equipos-industriales"],
            ["Ingeniería", "Soluciones a medida", "/2019/servicios/sistemas-de-extraccion-industrial"],
            ["Instalación", "Redes y extracción", "/2019/servicios/instalacion-de-redes-de-gas-propano-y-natural"],
            ["Soporte", "Mantenimiento técnico", "/2019/servicios/instalacion-reparacion-y-mantenimiento-de-equipos-a-gas-domesticos-e-industriales"],
          ].map(([title, text, href]) => (
            <Link key={title} href={href} className="group block px-5 py-7 transition-colors hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[var(--brand)] sm:px-7">
              <strong className="block text-sm font-black text-[var(--steel)] transition-colors group-hover:text-[var(--brand)]">{title}</strong>
              <span className="mt-1 block text-xs leading-5 text-slate-500">{text}</span>
            </Link>
          ))}
        </div>
      </section>

      <section id="servicios" className="scroll-mt-28 bg-white py-20 sm:py-28">
        <div className="mx-auto max-w-[1440px] px-4 sm:px-6 lg:px-10">
          <div className="grid gap-10 lg:grid-cols-[0.8fr_1.2fr] lg:gap-16">
            <div>
              <p className="text-xs font-black uppercase tracking-[0.2em] text-[var(--accent)]">{blocks.services?.eyebrow ?? "Qué hacemos"}</p>
              <h2 className="mt-4 text-4xl font-black tracking-[-0.045em] text-[var(--steel)] sm:text-5xl">
                {blocks.services?.title ?? "Una solución completa, no solo un equipo."}
              </h2>
              <p className="mt-5 max-w-xl text-base leading-7 text-slate-600">
                Gaspronal integra fabricación, gas, extracción y soporte técnico para resolver necesidades
                reales de operación.
              </p>
            </div>

            <div className="grid gap-px overflow-hidden rounded-[2rem] border border-slate-200 bg-slate-200 sm:grid-cols-2">
              {services.map((service) => {
                const Icon = service.icon;
                return (
                  <Link key={service.title} href={service.href} className="group block bg-white p-7 transition-colors hover:bg-[var(--brand-soft)] focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[var(--brand)]" aria-label={`Ver servicio: ${service.title}`}>
                    <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
                      <Icon size={23} />
                    </div>
                    <h3 className="mt-6 flex items-center gap-2 text-xl font-black tracking-[-0.02em] text-[var(--steel)] group-hover:text-[var(--brand)]">{service.title}<ArrowRight size={17} className="shrink-0 transition-transform group-hover:translate-x-1" /></h3>
                    <p className="mt-3 text-sm leading-6 text-slate-600">{service.description}</p>
                  </Link>
                );
              })}
            </div>
          </div>
        </div>
      </section>

      <section id="productos" className="scroll-mt-28 bg-[var(--surface-muted)] py-20 sm:py-28">
        <div className="mx-auto max-w-[1440px] px-4 sm:px-6 lg:px-10">
          <div className="flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
            <div>
              <p className="text-xs font-black uppercase tracking-[0.2em] text-[var(--accent)]">{blocks.products?.eyebrow ?? "Catálogo Gaspronal"}</p>
              <h2 className="mt-4 max-w-3xl text-4xl font-black tracking-[-0.045em] text-[var(--steel)] sm:text-5xl">
                {blocks.products?.title ?? "Equipamiento pensado para producción real."}
              </h2>
            </div>

            <div className="flex flex-col items-start gap-3 sm:items-end">
              <Link
                href="/productos"
                className="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-[var(--brand)] px-6 text-sm font-black text-white shadow-lg shadow-[var(--brand)]/15 transition hover:-translate-y-0.5 hover:bg-[var(--brand-hover)] hover:shadow-xl"
              >
                Ver catálogo completo
                <ArrowRight size={18} />
              </Link>
              <span className="inline-flex w-fit items-center rounded-full border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-600">
                Explora todos los productos disponibles
              </span>
            </div>
          </div>

          <div className="mt-10 grid gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
            {categories.map((category, index) => (
              <HomeCategoryCard
                key={category.id}
                id={category.id}
                name={category.name}
                slug={category.slug}
                imageUrl={category.image_url}
                index={index}
              />
            ))}         </div>

          {categories.length === 0 && <p className="mt-7 text-sm text-slate-500">No hay categorías con productos publicados disponibles.</p>}
        </div>
      </section>

      <ProductUseCasesCarousel products={useCases} />

      <section id="ingenieria" className="scroll-mt-28 bg-[var(--steel)] py-20 text-white sm:py-28">
        <div className="mx-auto grid max-w-[1440px] gap-12 px-4 sm:px-6 lg:grid-cols-[1.1fr_0.9fr] lg:px-10">
          <div>
            <p className="text-xs font-black uppercase tracking-[0.2em] text-[var(--accent)]">Desarrollo especial</p>
            <h2 className="mt-4 max-w-4xl text-4xl font-black tracking-[-0.05em] sm:text-6xl">
              Si el equipo que necesitas no existe, lo desarrollamos contigo.
            </h2>
          </div>
          <div className="lg:pt-10">
            <p className="text-base leading-7 text-slate-300 sm:text-lg">
              Gaspronal desarrolla equipos especiales en acero inoxidable a partir de las necesidades de
              operación de cada negocio: arepas, panadería, restaurantes, comidas rápidas y otros procesos
              de la industria de alimentos.
            </p>
            <a
              href={whatsappHref}
              target="_blank"
              rel="noreferrer"
              className="mt-8 inline-flex min-h-13 items-center justify-center gap-2 rounded-full bg-[var(--accent)] px-6 text-sm font-bold text-white transition hover:bg-[var(--accent-hover)]"
            >
              Hablemos de tu proyecto
              <ArrowRight size={18} />
            </a>
          </div>
        </div>
      </section>

      <section id="nosotros" className="scroll-mt-28 bg-white py-20 sm:py-28">
        <div className="mx-auto max-w-[1440px] px-4 sm:px-6 lg:px-10">
          <div className="grid overflow-hidden rounded-[2.25rem] border border-slate-200 lg:grid-cols-2">
            <div className="p-7 sm:p-10 lg:p-14">
              <p className="text-xs font-black uppercase tracking-[0.2em] text-[var(--accent)]">{blocks.application?.eyebrow ?? "Gaspronal"}</p>
              <h2 className="mt-4 text-4xl font-black tracking-[-0.045em] text-[var(--steel)] sm:text-5xl">
                {blocks.application?.title ?? "Tecnología aplicada a la operación."}
              </h2>
              <p className="mt-6 text-base leading-7 text-slate-600">
                {blocks.application?.description ?? "La experiencia de Gaspronal conecta diseño, fabricación, instalación y mantenimiento para entregar soluciones integrales relacionadas con gas propano, gas natural y equipos industriales."}
              </p>
              <div className="mt-8 grid gap-3">
                {advantages.map((item, index) => (
                  <div key={item} className="flex items-start gap-3 text-sm font-semibold text-slate-700">
                    <span className="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[var(--brand-soft)] text-[var(--brand)]">
                      <Check size={14} strokeWidth={3} />
                    </span>
                    {blocks.application?.[`advantage_${index + 1}`] ?? item}
                  </div>
                ))}
              </div>
            </div>

            {latestNota ? (
              <Link href={`/gaspro-notas/${latestNota.slug}`} className="group flex min-h-[420px] flex-col overflow-hidden bg-[var(--surface-muted)] transition-colors hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[var(--brand)]" aria-label={`Leer Gaspro-Nota: ${latestNota.title}`}>
                {(latestNota.featured_image || latestNota.og_image) && (
                  <div className="h-52 w-full overflow-hidden bg-slate-100 sm:h-60">
                    <img src={latestNota.featured_image || latestNota.og_image || ""} alt={latestNota.title} loading="lazy" className="h-full w-full object-cover transition-transform duration-300 group-hover:scale-[1.03]" />
                  </div>
                )}
                <div className="flex flex-1 flex-col justify-between p-7 sm:p-10 lg:p-12">
                  <div>
                    <span className="inline-flex rounded-full bg-white px-4 py-2 text-xs font-black uppercase tracking-[0.15em] text-[var(--brand)] shadow-sm">Última Gaspro-Nota</span>
                    {latestNota.published_at && <p className="mt-4 text-xs font-semibold text-slate-500">{new Date(latestNota.published_at).toLocaleDateString("es-CO", { timeZone: "UTC" })}</p>}
                    <h3 className="mt-5 text-3xl font-black tracking-[-0.035em] text-[var(--steel)] transition-colors group-hover:text-[var(--brand)] sm:text-4xl">{latestNota.title}</h3>
                  </div>
                  <div className="mt-8 border-l-4 border-[var(--accent)] pl-5">
                    {latestNota.excerpt && <p className="line-clamp-3 text-sm leading-6 text-slate-600">{plainExcerpt(latestNota.excerpt)}</p>}
                    <span className="mt-4 inline-flex items-center gap-2 text-sm font-black text-[var(--brand)]">Leer artículo completo <ArrowRight size={17} aria-hidden="true" /></span>
                  </div>
                </div>
              </Link>
            ) : (
              <div className="flex min-h-[420px] flex-col justify-between bg-[var(--surface-muted)] p-7 sm:p-10 lg:p-14">
                <div>
                  <span className="inline-flex rounded-full bg-white px-4 py-2 text-xs font-black uppercase tracking-[0.15em] text-[var(--brand)] shadow-sm">{blocks.application?.case_eyebrow ?? "Caso de aplicación"}</span>
                  <h3 className="mt-6 text-3xl font-black tracking-[-0.035em] text-[var(--steel)] sm:text-4xl">{blocks.application?.case_title ?? "Diseño de cocina, fabricación y extracción trabajando como un solo proyecto."}</h3>
                </div>
                <div className="mt-10 border-l-4 border-[var(--accent)] pl-5">
                  <p className="text-sm leading-6 text-slate-600">{blocks.application?.case_description ?? "El sitio histórico documenta proyectos donde Gaspronal ha integrado diseño de cocina, equipos industriales en acero inoxidable y sistemas de extracción."}</p>
                  <Link href="/gaspro-notas" className="mt-4 inline-flex items-center gap-2 text-sm font-black text-[var(--steel)] hover:text-[var(--brand)] hover:underline">{blocks.application?.case_footer ?? "Gaspro-notas · Casos de éxito"} <ArrowRight size={15} aria-hidden="true" /></Link>
                </div>
              </div>
            )}
          </div>
        </div>
      </section>

      <section id="contacto" className="scroll-mt-28 border-t border-slate-200 bg-[var(--surface-muted)] py-20 sm:py-24">
        <div className="mx-auto max-w-[1440px] px-4 sm:px-6 lg:px-10">
          <div className="grid gap-10 lg:grid-cols-[0.9fr_1.1fr]">
            <div>
              <p className="text-xs font-black uppercase tracking-[0.2em] text-[var(--accent)]">Contacto</p>
              <h2 className="mt-4 max-w-xl text-4xl font-black tracking-[-0.045em] text-[var(--steel)] sm:text-5xl">
                Empecemos por entender qué necesitas producir.
              </h2>
              <p className="mt-5 max-w-lg text-base leading-7 text-slate-600">
                Un asesor puede orientarte sobre equipos, fabricación especial, redes de gas, instalación o
                servicio técnico.
              </p>
              <a
                href={whatsappHref}
                target="_blank"
                rel="noreferrer"
                className="mt-8 inline-flex min-h-13 items-center justify-center gap-2 rounded-full bg-[var(--accent)] px-6 text-sm font-bold text-white transition hover:bg-[var(--accent-hover)]"
              >
                Solicitar asesoría
                <ArrowRight size={18} />
              </a>
            </div>

            <div className="min-w-0">
              <ContactForm />
            </div>
          </div>
          <InstagramFeed posts={instagramPosts} />

          <div className="mt-8 grid w-full grid-cols-1 gap-4 md:grid-cols-2 md:gap-6">
            <article className="rounded-[2rem] border border-slate-200 bg-white p-7">
              <p className="text-xs font-black uppercase tracking-[0.16em] text-[var(--brand)]">Medellín, Antioquia</p>
              <h3 className="mt-4 text-xl font-black text-[var(--steel)]">{GASPRONAL_MEDELLIN_LOCATIONS.sales.title}</h3>
              <a href={GASPRONAL_MEDELLIN_MAP_HREF} target="_blank" rel="noopener noreferrer" className="mt-4 block text-sm leading-6 text-slate-600 underline decoration-slate-300 underline-offset-4 hover:text-[var(--brand)]">
                {GASPRONAL_MEDELLIN_LOCATIONS.sales.address}<br />
                {GASPRONAL_MEDELLIN_LOCATIONS.zone}<br />
                {GASPRONAL_MEDELLIN_LOCATIONS.city}
              </a>
              <p className="mt-3 text-sm font-semibold leading-6 text-slate-700">
                CONTACTO: {GASPRONAL_MEDELLIN_LOCATIONS.sales.phones.map((phone, index) => (
                  <span key={phone}>
                    {index > 0 && " - "}
                    <a className="inline-block py-2 hover:text-[var(--brand)]" href={`tel:+57${phone}`}>{phone}</a>
                  </span>
                ))}
              </p>
              <div className="mt-6 border-t border-slate-200 pt-6">
                <h3 className="text-xl font-black text-[var(--steel)]">{GASPRONAL_MEDELLIN_LOCATIONS.factory.title}</h3>
                <p className="mt-4 text-sm leading-6 text-slate-600">
                  {GASPRONAL_MEDELLIN_LOCATIONS.factory.address}<br />
                  {GASPRONAL_MEDELLIN_LOCATIONS.zone}<br />
                  {GASPRONAL_MEDELLIN_LOCATIONS.city}
                </p>
                <p className="mt-3 text-sm font-semibold leading-6 text-slate-700">
                  CONTACTO: <a className="inline-block py-2 hover:text-[var(--brand)]" href={`tel:+57${GASPRONAL_MEDELLIN_LOCATIONS.factory.phones[0]}`}>{GASPRONAL_MEDELLIN_LOCATIONS.factory.phones[0]}</a>
                </p>
              </div>
              <div className="mt-6 space-y-2 text-sm font-semibold text-slate-700">
                <a className="block break-all hover:text-[var(--brand)]" href="mailto:servicioalcliente@gaspronal.com">
                  servicioalcliente@gaspronal.com
                </a>
              </div>
            </article>

            <article className="rounded-[2rem] border border-slate-200 bg-white p-7">
              <p className="text-xs font-black uppercase tracking-[0.16em] text-[var(--brand)]">Caucasia, Antioquia</p>
              <h3 className="mt-4 text-xl font-black text-[var(--steel)]">Almacén industrial</h3>
              <p className="mt-4 text-sm leading-6 text-slate-600">
                Carrera 9 No. 22-40<br />
                Barrio Kennedy
              </p>
              <p className="mt-6 text-sm leading-6 text-slate-500">
                Atención de lunes a sábado. Consulta disponibilidad y horario antes de desplazarte.
              </p>
            </article>
          </div>


          <div className="mt-10 overflow-hidden rounded-[2rem] border border-slate-200 bg-white shadow-sm">
            <iframe
              title="Ubicación del punto de venta de equipos Gaspronal en Medellín"
              src={GASPRONAL_MEDELLIN_MAP_EMBED_SRC}
              loading="lazy"
              referrerPolicy="no-referrer-when-downgrade"
              allowFullScreen
              className="h-[300px] w-full border-0 sm:h-[400px]"
            />
            <div className="flex flex-col gap-5 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-7">
              <div>
                <h3 className="text-lg font-black text-[var(--steel)]">{GASPRONAL_MEDELLIN_LOCATIONS.sales.title}</h3>
                <p className="mt-1 text-sm text-slate-600">{GASPRONAL_MEDELLIN_LOCATIONS.sales.address} · {GASPRONAL_MEDELLIN_LOCATIONS.zone} · {GASPRONAL_MEDELLIN_LOCATIONS.city}</p>
                <a href={GASPRONAL_MEDELLIN_MAP_HREF} target="_blank" rel="noopener noreferrer" className="mt-3 inline-flex min-h-11 items-center gap-2 text-sm font-bold text-[var(--brand)] hover:underline">
                  Abrir en Google Maps <ArrowRight size={16} aria-hidden="true" />
                </a>
              </div>
              <LocationWhatsAppModal />
            </div>
          </div>
        </div>
      </section>

      <footer className="bg-[var(--steel)] text-white">
        <div className="mx-auto grid max-w-[1440px] gap-10 px-4 py-12 sm:px-6 lg:grid-cols-[1fr_auto] lg:px-10">
          <div>
            <Image
              src="/programandoweb/brand/logo-gaspronal-horizontal-white.png"
              alt="Gaspronal"
              width={220}
              height={78}
              className="h-auto w-[180px] brightness-0 invert"
            />
            <p className="mt-5 max-w-xl text-sm leading-6 text-slate-300">
              Soluciones industriales en fabricación de equipos, gas, extracción y servicio técnico.
            </p>
            <SocialLinks className="mt-5 text-white" />
          </div>
          <div className="grid grid-cols-2 gap-x-10 gap-y-3 text-sm font-semibold text-slate-300">
            <a className="hover:text-white" href="#productos">Productos</a>
            <a className="hover:text-white" href="#servicios">Servicios</a>
            <a className="hover:text-white" href="#ingenieria">A medida</a>
            <Link className="hover:text-white" href="/gaspro-notas">Gaspro-notas</Link>
            <Link className="hover:text-white" href="/contratos-de-venta">Contratos de venta</Link>
            <a className="hover:text-white" href="#contacto">Contacto</a>
          </div>
        </div>
        <div className="border-t border-white/10">
          <div className="mx-auto flex max-w-[1440px] flex-col gap-2 px-4 py-5 text-xs text-slate-400 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:px-6 lg:px-10">
            <span>© {new Date().getFullYear()} Gaspronal Industrias y Servicios S.A.S.</span>
            <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
              <span>Desarrollado por</span>
              <a href="https://www.programandoweb.net/jorge-mendez" target="_blank" rel="noopener noreferrer" className="font-semibold text-white transition hover:text-[var(--accent)] hover:underline">Jorge Méndez</a>
              <span aria-hidden="true">|</span>
              <a href="https://www.programandoweb.net/" target="_blank" rel="noopener noreferrer" className="font-semibold text-white transition hover:text-[var(--accent)] hover:underline">Programandoweb.net</a>
            </div>
            <span>Medellín · Colombia</span>
          </div>
        </div>
      </footer>
    </main>
  );
}

