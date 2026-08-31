"use client"

import type { Control } from "react-hook-form"

import {
  FormControl,
  FormDescription,
  FormField,
  FormItem,
  FormLabel,
  FormMessage,
} from "@/components/ui/form"
import { Input } from "@/components/ui/input"
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select"
import { Textarea } from "@/components/ui/textarea"
import { BUSINESS_TYPES, CMS_OPTIONS, type WebsiteFormValues } from "@/lib/validations/websites"

/**
 * Shared between CreateWebsiteDialog and EditWebsiteDialog (spec §7's
 * field list) so the ~14 fields aren't maintained twice (CLAUDE.md "one
 * source of truth").
 */
export function WebsiteFormFields({ control }: { control: Control<WebsiteFormValues> }) {
  return (
    <div className="space-y-4">
      <FormField
        control={control}
        name="name"
        render={({ field }) => (
          <FormItem>
            <FormLabel>Website name</FormLabel>
            <FormControl>
              <Input autoFocus placeholder="Acme Growth Co" {...field} />
            </FormControl>
            <FormMessage />
          </FormItem>
        )}
      />
      <FormField
        control={control}
        name="url"
        render={({ field }) => (
          <FormItem>
            <FormLabel>URL</FormLabel>
            <FormControl>
              <Input placeholder="https://acme.com" {...field} />
            </FormControl>
            <FormDescription>The domain is derived from this URL automatically.</FormDescription>
            <FormMessage />
          </FormItem>
        )}
      />

      <div className="grid grid-cols-2 gap-4">
        <FormField
          control={control}
          name="business_name"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Business name</FormLabel>
              <FormControl>
                <Input placeholder="Acme Inc." {...field} />
              </FormControl>
              <FormMessage />
            </FormItem>
          )}
        />
        <FormField
          control={control}
          name="industry"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Industry</FormLabel>
              <FormControl>
                <Input placeholder="SaaS, Healthcare, …" {...field} />
              </FormControl>
              <FormMessage />
            </FormItem>
          )}
        />
      </div>

      <FormField
        control={control}
        name="business_description"
        render={({ field }) => (
          <FormItem>
            <FormLabel>Business description</FormLabel>
            <FormControl>
              <Textarea rows={3} placeholder="What does this business do?" {...field} />
            </FormControl>
            <FormMessage />
          </FormItem>
        )}
      />

      <div className="grid grid-cols-2 gap-4">
        <FormField
          control={control}
          name="business_type"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Business type</FormLabel>
              <Select value={field.value} onValueChange={field.onChange}>
                <FormControl>
                  <SelectTrigger className="w-full">
                    <SelectValue placeholder="Select a type" />
                  </SelectTrigger>
                </FormControl>
                <SelectContent>
                  {BUSINESS_TYPES.map((type) => (
                    <SelectItem key={type.value} value={type.value}>
                      {type.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <FormMessage />
            </FormItem>
          )}
        />
        <FormField
          control={control}
          name="cms"
          render={({ field }) => (
            <FormItem>
              <FormLabel>CMS</FormLabel>
              <Select value={field.value} onValueChange={field.onChange}>
                <FormControl>
                  <SelectTrigger className="w-full">
                    <SelectValue placeholder="Select a CMS" />
                  </SelectTrigger>
                </FormControl>
                <SelectContent>
                  {CMS_OPTIONS.map((option) => (
                    <SelectItem key={option.value} value={option.value}>
                      {option.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
              <FormMessage />
            </FormItem>
          )}
        />
      </div>

      <div className="grid grid-cols-3 gap-4">
        <FormField
          control={control}
          name="target_countries"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Target countries</FormLabel>
              <FormControl>
                <Input placeholder="US, GB" {...field} />
              </FormControl>
              <FormDescription>Comma-separated ISO codes.</FormDescription>
              <FormMessage />
            </FormItem>
          )}
        />
        <FormField
          control={control}
          name="target_cities"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Target cities</FormLabel>
              <FormControl>
                <Input placeholder="Austin, Denver" {...field} />
              </FormControl>
              <FormDescription>Comma-separated.</FormDescription>
              <FormMessage />
            </FormItem>
          )}
        />
        <FormField
          control={control}
          name="target_languages"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Target languages</FormLabel>
              <FormControl>
                <Input placeholder="en, de" {...field} />
              </FormControl>
              <FormDescription>Comma-separated ISO codes.</FormDescription>
              <FormMessage />
            </FormItem>
          )}
        />
      </div>

      <FormField
        control={control}
        name="target_audience"
        render={({ field }) => (
          <FormItem>
            <FormLabel>Target audience</FormLabel>
            <FormControl>
              <Textarea rows={2} placeholder="Who is this website trying to reach?" {...field} />
            </FormControl>
            <FormMessage />
          </FormItem>
        )}
      />

      <div className="grid grid-cols-2 gap-4">
        <FormField
          control={control}
          name="main_services"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Main services / products</FormLabel>
              <FormControl>
                <Input placeholder="Widgets, Consulting" {...field} />
              </FormControl>
              <FormDescription>Comma-separated.</FormDescription>
              <FormMessage />
            </FormItem>
          )}
        />
        <FormField
          control={control}
          name="competitors"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Competitors</FormLabel>
              <FormControl>
                <Input placeholder="competitor.com" {...field} />
              </FormControl>
              <FormDescription>Comma-separated URLs.</FormDescription>
              <FormMessage />
            </FormItem>
          )}
        />
      </div>

      {/* spec §23 Local SEO fields (Phase 9) -- never invented, so all optional. */}
      <div className="grid grid-cols-2 gap-4">
        <FormField
          control={control}
          name="address"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Address</FormLabel>
              <FormControl>
                <Input placeholder="123 Main St, Hyderabad" {...field} />
              </FormControl>
              <FormMessage />
            </FormItem>
          )}
        />
        <FormField
          control={control}
          name="phone"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Phone</FormLabel>
              <FormControl>
                <Input placeholder="+91-40-1234-5678" {...field} />
              </FormControl>
              <FormMessage />
            </FormItem>
          )}
        />
      </div>

      <div className="grid grid-cols-2 gap-4">
        <FormField
          control={control}
          name="opening_hours"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Opening hours</FormLabel>
              <FormControl>
                <Input placeholder="mon: 9-5, tue: 9-5" {...field} />
              </FormControl>
              <FormDescription>Comma-separated &quot;day: hours&quot; pairs.</FormDescription>
              <FormMessage />
            </FormItem>
          )}
        />
        <FormField
          control={control}
          name="service_areas"
          render={({ field }) => (
            <FormItem>
              <FormLabel>Service areas</FormLabel>
              <FormControl>
                <Input placeholder="Hyderabad, Secunderabad" {...field} />
              </FormControl>
              <FormDescription>Comma-separated.</FormDescription>
              <FormMessage />
            </FormItem>
          )}
        />
      </div>
    </div>
  )
}
