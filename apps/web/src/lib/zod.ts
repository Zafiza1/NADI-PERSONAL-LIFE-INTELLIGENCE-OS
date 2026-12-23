import { z } from 'zod'

// Zod probes for eval() to compile schemas; the production Content-Security-Policy forbids it. Import before any schema.
z.config({ jitless: true })
