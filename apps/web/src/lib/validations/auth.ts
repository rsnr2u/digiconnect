import { z } from "zod"

export const loginSchema = z.object({
  email: z.email("Enter a valid email address."),
  password: z.string().min(1, "Password is required."),
})

export type LoginValues = z.infer<typeof loginSchema>

export const registerSchema = z
  .object({
    name: z.string().trim().min(2, "Enter your full name."),
    email: z.email("Enter a valid email address."),
    password: z
      .string()
      .min(8, "Password must be at least 8 characters."),
    passwordConfirmation: z.string(),
  })
  .refine((data) => data.password === data.passwordConfirmation, {
    message: "Passwords do not match.",
    path: ["passwordConfirmation"],
  })

export type RegisterValues = z.infer<typeof registerSchema>

export const forgotPasswordSchema = z.object({
  email: z.email("Enter a valid email address."),
})

export type ForgotPasswordValues = z.infer<typeof forgotPasswordSchema>

export const resetPasswordSchema = z
  .object({
    password: z.string().min(8, "Password must be at least 8 characters."),
    passwordConfirmation: z.string(),
  })
  .refine((data) => data.password === data.passwordConfirmation, {
    message: "Passwords do not match.",
    path: ["passwordConfirmation"],
  })

export type ResetPasswordValues = z.infer<typeof resetPasswordSchema>

export const updateProfileSchema = z.object({
  name: z.string().trim().min(2, "Enter your full name."),
  email: z.email("Enter a valid email address."),
})

export type UpdateProfileValues = z.infer<typeof updateProfileSchema>

export const updatePasswordSchema = z
  .object({
    currentPassword: z.string().min(1, "Enter your current password."),
    password: z.string().min(8, "Password must be at least 8 characters."),
    passwordConfirmation: z.string(),
  })
  .refine((data) => data.password === data.passwordConfirmation, {
    message: "Passwords do not match.",
    path: ["passwordConfirmation"],
  })

export type UpdatePasswordValues = z.infer<typeof updatePasswordSchema>

export const createOrganizationSchema = z.object({
  name: z.string().trim().min(2, "Enter a workspace name."),
})

export type CreateOrganizationValues = z.infer<typeof createOrganizationSchema>

export const inviteMemberSchema = z.object({
  email: z.email("Enter a valid email address."),
  role: z.enum(["admin", "manager", "member", "viewer"]),
})

export type InviteMemberValues = z.infer<typeof inviteMemberSchema>
