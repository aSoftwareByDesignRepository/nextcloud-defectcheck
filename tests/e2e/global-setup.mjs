import { acquireSharedInstanceLock } from './shared-instance-lock.mjs'
import { resetE2eUserState } from '../../../_shared/e2e/reset-e2e-user-state.mjs'
import { clearLoginThrottle } from './helpers/session-cache.mjs'

export default async function globalSetup() {
	await acquireSharedInstanceLock('defectcheck')
	resetE2eUserState()
	// e2e_suite_auth_self_dos: start each run with an empty brute-force
	// table so the two priming UI logins (one per fixture user; the rest
	// of the suite reuses cached session jars) cannot inherit a sibling
	// lane's throttle debt.
	clearLoginThrottle()
}
