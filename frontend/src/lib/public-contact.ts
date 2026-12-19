export const GASPRONAL_WHATSAPP_NUMBER = "573045527575";

export const GASPRONAL_WHATSAPP_HREF =
  `https://wa.me/${GASPRONAL_WHATSAPP_NUMBER}?text=Hola%20Gaspronal,%20quiero%20recibir%20asesor%C3%ADa%20para%20mi%20proyecto.`;

export const GASPRONAL_MEDELLIN_LOCATIONS = {
  sales: {
    title: "PUNTO DE VENTA EQUIPOS",
    address: "CRA 55 NO. 29D-29 LOCAL 101",
    phones: ["3045527575", "3165251351"],
  },
  factory: {
    title: "FÁBRICA Y ADMINISTRACIÓN",
    address: "CALLE 30 NO. 55-91",
    phones: ["3014464898"],
  },
  zone: "ZONA INDUSTRIAL DE BELÉN",
  city: "MEDELLÍN, ANTIOQUIA",
} as const;

const medellinSalesMapQuery = encodeURIComponent(
  `Carrera 55 No. 29D-29 Local 101, ${GASPRONAL_MEDELLIN_LOCATIONS.zone}, ${GASPRONAL_MEDELLIN_LOCATIONS.city}, Colombia`,
);

export const GASPRONAL_MEDELLIN_MAP_HREF =
  `https://www.google.com/maps/search/?api=1&query=${medellinSalesMapQuery}`;

export const GASPRONAL_MEDELLIN_MAP_EMBED_SRC =
  `https://maps.google.com/maps?q=${medellinSalesMapQuery}&z=17&output=embed`;

