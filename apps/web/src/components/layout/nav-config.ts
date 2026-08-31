import type { LucideIcon } from "lucide-react"
import {
  BarChart3,
  Bot,
  CreditCard,
  Globe,
  LayoutDashboard,
  Plug,
  Settings,
} from "lucide-react"

export interface NavItem {
  title: string
  href: string
  icon: LucideIcon
  /** Which product phase actually implements this yet (spec §40). */
  phase: number
}

// Top-level navigation per spec §27. The per-website sub-navigation
// (Overview / Audit / Pages / Keywords / Competitors / Content / Internal
// Links / GEO / AEO / Local SEO / Reports) is nested under a website once
// website management exists (Phase 3) -- see apps/web/src/app/(dashboard)/websites.
export const mainNav: NavItem[] = [
  { title: "Dashboard", href: "/dashboard", icon: LayoutDashboard, phase: 1 },
  { title: "Websites", href: "/dashboard/websites", icon: Globe, phase: 3 },
  { title: "AI Growth Agent", href: "/dashboard/ai-agent", icon: Bot, phase: 7 },
  { title: "Integrations", href: "/dashboard/integrations", icon: Plug, phase: 10 },
  { title: "Reports", href: "/dashboard/reports", icon: BarChart3, phase: 11 },
  { title: "Billing", href: "/dashboard/billing", icon: CreditCard, phase: 12 },
  { title: "Settings", href: "/dashboard/settings", icon: Settings, phase: 2 },
]
