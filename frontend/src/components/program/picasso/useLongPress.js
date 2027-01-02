import { onScopeDispose } from 'vue'

const LONG_PRESS_DURATION = 400
const MOVE_TOLERANCE = 10

/**
 * Forwards mouse input directly to the drag & drop listeners.
 * Touch and pen input is only forwarded after a long press, so that swiping still scrolls.
 *
 * @param enabled {Ref<boolean>} long press is disabled if enabled=false
 * @param newEnabled {Ref<boolean>} long press on empty space is disabled if newEnabled=false
 * @param dragAndDrop {{listeners: object, startResize: (entry: object) => void, cancel: () => void}}
 * @returns
 */
export function useLongPress(enabled, newEnabled, { listeners, startResize, cancel }) {
  /**
   * internal data (not exposed)
   */

  // press which is currently held down (null = no press ongoing)
  let press = null

  // last pointerdown event on an entry, with its v-calendar payload
  let entryDown = null

  // removes the listeners on the pressed element
  let touchListeners = null

  /**
   * internal methods
   */

  const isMouse = (nativeEvent) => nativeEvent.pointerType === 'mouse'

  const isActivePress = (nativeEvent) =>
    press?.active && press.pointerId === nativeEvent.pointerId

  const endPress = () => {
    if (!press) {
      return
    }
    clearTimeout(press.timer)
    press.pointerListeners.abort()
    press = null
  }

  const activatePress = () => {
    if (!enabled.value) {
      endPress()
      return
    }
    press.active = true
    // without releasing the capture, all move events would stay on the starting day
    press.target.releasePointerCapture?.(press.pointerId)
    navigator.vibrate?.(30)
    press.start()
  }

  const onPointerMove = (nativeEvent) => {
    if (nativeEvent.pointerId !== press.pointerId || press.moved) {
      return
    }
    press.moved =
      Math.abs(nativeEvent.x - press.x) > MOVE_TOLERANCE ||
      Math.abs(nativeEvent.y - press.y) > MOVE_TOLERANCE

    if (press.moved && !press.active) {
      endPress()
    }
  }

  const onPointerUp = (nativeEvent) => {
    if (nativeEvent.pointerId !== press.pointerId) {
      return
    }
    if (press.active) {
      listeners.timeMouseUp(nativeEvent)
    }
    endPress()
  }

  const onPointerCancel = (nativeEvent) => {
    if (nativeEvent.pointerId !== press.pointerId) {
      return
    }
    if (press.active) {
      cancel()
    }
    endPress()
  }

  const preventDefaultIfActive = (nativeEvent) => {
    if (press?.active && nativeEvent.cancelable) {
      nativeEvent.preventDefault()
    }
  }

  // The listeners are added to the pressed element itself, because touch events are still sent
  // to this element after it was removed from the DOM by dragging the entry to another day
  const addTouchListeners = (currentPress) => {
    touchListeners?.abort()
    touchListeners = new AbortController()
    const options = { passive: false, signal: touchListeners.signal }

    // press is already cleared by pointerup when touchend is triggered
    const preventClick = (nativeEvent) => {
      if (currentPress.active && nativeEvent.cancelable) {
        nativeEvent.preventDefault()
      }
    }

    // prevents scrolling
    currentPress.target.addEventListener('touchmove', preventDefaultIfActive, options)
    // prevents the click after the long press
    currentPress.target.addEventListener('touchend', preventClick, options)
    currentPress.target.addEventListener(
      'contextmenu',
      (e) => e.preventDefault(),
      options
    )
  }

  const startPress = (nativeEvent, start) => {
    if (press) {
      // a second finger aborts a pending long press, but is ignored during drag & drop
      if (!press.active) {
        endPress()
      }
      return
    }

    if (!enabled.value || !nativeEvent.isPrimary) {
      return
    }

    const pointerListeners = new AbortController()
    press = {
      pointerId: nativeEvent.pointerId,
      target: nativeEvent.target,
      x: nativeEvent.x,
      y: nativeEvent.y,
      active: false,
      moved: false,
      timer: setTimeout(activatePress, LONG_PRESS_DURATION),
      pointerListeners,
      start,
    }

    const options = { capture: true, signal: pointerListeners.signal }
    window.addEventListener('pointermove', onPointerMove, options)
    window.addEventListener('pointerup', onPointerUp, options)
    window.addEventListener('pointercancel', onPointerCancel, options)
    // prevents scrolling and zooming with a second finger during drag & drop
    const touchOptions = { ...options, passive: false }
    window.addEventListener('touchstart', preventDefaultIfActive, touchOptions)
    window.addEventListener('touchmove', preventDefaultIfActive, touchOptions)
    addTouchListeners(press)
  }

  /**
   * exposed methods
   */

  // triggered with pointerdown event on a calendar entry (always before timeMouseDown)
  const entryMouseDown = (nativeEvent, payload) => {
    if (isMouse(nativeEvent)) {
      listeners.entryMouseDown(nativeEvent, payload)
      return
    }
    entryDown = { nativeEvent, payload }
  }

  // triggered with pointerdown event anywhere on the calendar (independent of clicking on entry or not)
  const timeMouseDown = (nativeEvent, tms) => {
    if (isMouse(nativeEvent)) {
      listeners.timeMouseDown(nativeEvent, tms)
      return
    }

    const payload = entryDown?.nativeEvent === nativeEvent ? entryDown.payload : null
    entryDown = null

    if (!payload && !newEnabled.value) {
      return
    }

    startPress(nativeEvent, () => {
      if (payload) {
        listeners.entryMouseDown(nativeEvent, payload)
        payload.event.isMoving = true
      }
      listeners.timeMouseDown(nativeEvent, tms)
    })
  }

  const timeMouseMove = (nativeEvent, tms) => {
    if (isMouse(nativeEvent) || (isActivePress(nativeEvent) && press.moved)) {
      listeners.timeMouseMove(nativeEvent, tms)
    }
  }

  // for touch and pen, this is handled by onPointerUp
  const timeMouseUp = (nativeEvent) => {
    if (isMouse(nativeEvent)) {
      listeners.timeMouseUp(nativeEvent)
    }
  }

  // needs to be called manually from resize handle
  const startResizeOnPress = (nativeEvent, entry) => {
    if (isMouse(nativeEvent)) {
      startResize(entry)
      return
    }
    startPress(nativeEvent, () => {
      startResize(entry)
      entry.isResizing = true
    })
  }

  onScopeDispose(() => {
    endPress()
    touchListeners?.abort()
  })

  return {
    vCalendarListeners: {
      entryMouseDown,
      timeMouseDown,
      timeMouseMove,
      timeMouseUp,
    },
    startResize: startResizeOnPress,
  }
}
