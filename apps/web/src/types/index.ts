export type ID = string
type Named = { id: ID; name: string }

export interface Settings {
  locale: string; timezone: string; currency: string; theme: 'dark' | 'light' | 'system'
  daily_capacity_minutes: number; ai_provider: 'off' | 'ollama' | 'external'; ai_external_consent: boolean
  reminder_time: string | null; event_lead_minutes: number | null; push_details: boolean; onboarded_at: string | null
}
export interface User { id: ID; name: string; email: string; created_at: string; settings: Settings; currencies: Record<string, number> }

export type NodeType = 'goal' | 'project' | 'milestone' | 'task' | 'event' | 'memory' | 'transaction' | 'habit' | 'capture'
export interface LifeNode { id: ID; type: NodeType; title: string }
export interface Related { node: LifeNode; kind: string; relationship_id: ID | null }
export interface LifeEvent { id: ID; kind: string; title: string; occurred_at: string; node: LifeNode; meta: Record<string, string | number> | null }

export type TaskStatus = 'pending' | 'in_progress' | 'completed' | 'cancelled'
export type Priority = 'low' | 'medium' | 'high' | 'urgent'
export type Recurrence = 'daily' | 'weekly' | 'monthly' | 'yearly'
export interface Task {
  recurrence: Recurrence | null; next?: { id: ID; due_date: string } | null
  id: ID; title: string; description: string | null; status: TaskStatus; priority: Priority; category: string | null
  start_date: string | null; due_date: string | null; estimated_minutes: number | null; completed_at: string | null
  project_id: ID | null; milestone_id: ID | null; goal_id: ID | null; version: number; project?: Named | null; goal?: Named | null
}
export interface CalendarEvent { id: ID; title: string; description: string | null; location: string | null; starts_at: string; ends_at: string; project_id: ID | null }
export interface Milestone { id: ID; project_id: ID; name: string; due_date: string | null; completed_at: string | null }
export interface Project {
  id: ID; name: string; description: string | null; status: string; goal_id: ID | null; goal?: Named | null
  start_date: string | null; deadline: string | null; progress: number; progress_source: string; progress_override: number | null
  tasks_total: number; tasks_done: number; milestones_total: number; milestones?: Milestone[]
}
export interface Goal {
  id: ID; name: string; description: string | null; status: string; life_area_id: ID | null; life_area?: Named | null
  target_date: string | null; progress: number; progress_source: string; progress_override: number | null
  target_amount_minor: number | null; currency: string | null; saved_amount_minor: number; projects_count: number
}

export interface Account { id: ID; name: string; type: string; currency: string; opening_balance_minor: number; balance_minor: number; transactions_count: number; archived_at: string | null }
export interface Category { id: ID; name: string; kind: 'income' | 'expense' }
export interface Transaction {
  id: ID; type: 'income' | 'expense' | 'transfer'; account_id: ID; to_account_id: ID | null; category_id: ID | null; goal_id: ID | null
  amount_minor: number; to_amount_minor: number | null; currency: string; date: string; description: string; notes: string | null
  account?: Named; to_account?: Named | null; category?: Named | null; goal?: Named | null
}
export interface RecurringTransaction extends Omit<Transaction, 'date' | 'notes' | 'to_amount_minor'> { frequency: Recurrence; next_date: string }
export interface Totals { income_minor: number; expense_minor: number; net_minor: number }
export interface FinanceSummary extends Totals {
  month: string; currency: string; total_balance_minor: number; previous: Totals
  by_category: { category_id: ID | null; name: string; total_minor: number }[]; trend: (Totals & { month: string })[]
}
export interface Budget {
  id: ID; category_id: ID | null; category?: Named | null; month: string; amount_minor: number; currency: string
  used_minor: number; remaining_minor: number; percent: number; level: 'ok' | 'near' | 'over'
}

export type MemoryType = 'note' | 'idea' | 'learning' | 'reflection' | 'decision' | 'information'
export interface Memory {
  id: ID; type: MemoryType; title: string; body: string | null; is_favorite: boolean; archived_at: string | null; version: number
  created_at: string; updated_at: string; project_id: ID | null; goal_id: ID | null; tags: Named[]; project?: Named | null; goal?: Named | null
  decision: { rationale: string | null; alternatives: string | null; decided_on: string | null; review_on: string | null } | null
}

export type ProposalAction = 'create_task' | 'create_transaction' | 'create_memory' | 'create_project'
export interface Proposal {
  id: ID; action: ProposalAction; payload: Record<string, unknown>; origin: 'rules' | 'ai'; confidence: 'low' | 'medium' | 'high'
  questions: string[] | null; status: 'pending' | 'approved' | 'rejected'; result_id: ID | null
}
export interface Capture { id: ID; content: string; status: string; source: string; captured_at: string; proposals: Proposal[] }

export interface Habit {
  id: ID; name: string; weekdays: number[]; routine_id: ID | null; routine?: (Named & { time_of_day: string }) | null
  scheduled_today: boolean; done_today: boolean; streak: number; week: { date: string; scheduled: boolean; done: boolean }[]
}
export interface Routine extends Named { time_of_day: string }
export interface Skill extends Named { level: number; target_level: number; notes: string | null; goal_id: ID | null; goal?: Named | null }

export interface WorkDay { date: string; task_minutes: number; event_minutes: number; total_minutes: number; percent: number; level: 'ok' | 'high' | 'over' }
export interface Conflict { events: { id: ID; title: string; starts_at: string; ends_at: string }[]; overlap_minutes: number }
export interface Deadline { type: NodeType; id: ID; title: string; date: string; days_left: number; project_id?: ID }
export interface ImpactOverview {
  conflicts: Conflict[]; deadlines: Deadline[]
  workload: { days: WorkDay[]; capacity_minutes: number; overloaded_days: number; assumptions: string[] }
}
export interface Simulation {
  scenarios: { key: string; name: string; impact: string; benefits: string[]; risks: string[]; metrics: { label: string; value: string; kind: 'calculated' | 'estimate' }[] }[]
  assumptions: string[]; limitations: string[]; sources: { label: string; count?: number; value?: string; to: string }[]
}
export interface SavedScenario { id: ID; name: string; kind: string; result: Simulation; created_at: string }

export interface Dashboard {
  date: string; priorities: Task[]; upcoming: Task[]; counts: { overdue: number; open: number; inbox: number }
  schedule: CalendarEvent[]; conflicts: Conflict[]; projects: Project[]; goals: Goal[]; habits: Habit[]
  finance: Totals & { month: string; currency: string; total_balance_minor: number; today: Totals; budget_alerts: Budget[] }
  memories: Pick<Memory, 'id' | 'type' | 'title' | 'created_at'>[]; activity: LifeEvent[]; workload: WorkDay
  recommendations: { level: 'info' | 'warning' | 'danger'; text: string; to: string }[]
}
export interface Review {
  from: string; to: string; completed: Task[]; incomplete: Task[]; next: Task[]; finance: Totals & { currency: string }
  memories: Pick<Memory, 'id' | 'type' | 'title'>[]; habits_done: number
}
export interface AiMessage { id: ID; conversation_id: ID; role: 'user' | 'assistant'; content: string; sources: { type: string; id: ID | null; title: string }[] | null; proposals?: Proposal[] }
export interface Conversation { id: ID; title: string; updated_at: string }
