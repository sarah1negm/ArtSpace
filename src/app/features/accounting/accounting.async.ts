/**
 * Runs `next` with the result now when it is already available, or when the promise settles.
 * Accounting pages use this so the same handler works with browser records (instant)
 * and Laravel (asynchronous) without changing when the screen updates in either case.
 */
export function settle<T>(value: T | Promise<T>, next: (result: T) => void): void {
  if (value instanceof Promise) void value.then(next);
  else next(value);
}
