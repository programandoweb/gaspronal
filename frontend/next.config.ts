import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  poweredByHeader: false,
  // Vercel packages Next.js natively; Docker requires the standalone server.
  output: process.env.VERCEL === "1" ? undefined : "standalone",
  images: {
    formats: ["image/avif", "image/webp"],
  },
  async redirects() {
    return [
      {
        source: "/:year(\\d{4})/gaspro-notas/:slug",
        destination: "/gaspro-notas/:slug",
        permanent: true,
      },
      {
        source: "/:year(\\d{4})/productos/categoria/:slug",
        destination: "/productos/categoria/:slug",
        permanent: true,
      },
      {
        source: "/:year(\\d{4})/productos/:slug",
        destination: "/productos/:slug",
        permanent: true,
      },
      {
        source: "/:year(\\d{4})/productos",
        destination: "/productos",
        permanent: true,
      },
    ];
  },
  async headers() {
    return [
      {
        source: "/reset-password",
        headers: [
          { key: "Referrer-Policy", value: "no-referrer" },
          { key: "Cache-Control", value: "no-store" },
        ],
      },
    ];
  },
};

export default nextConfig;
