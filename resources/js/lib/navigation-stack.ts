/** Sent when a sidebar or top-level menu item starts a new trail. */
export const navigationResetHeaders = { 'X-Navigation': 'reset' };

/** Sent when Back leaves the current screen and returns to the previous one. */
export const navigationPopHeaders = { 'X-Navigation': 'pop' };

/** Sent when a same-page navigation should remain available as a Back target. */
export const navigationPushHeaders = { 'X-Navigation': 'push' };
