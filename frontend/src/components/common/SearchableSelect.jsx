import { useEffect, useRef, useState } from 'react'
import { ChevronDown, Search } from 'lucide-react'

export default function SearchableSelect({ label, placeholder, searchLabel, value, options, term, onSearch, onChange, emptyText, disabled = false }) {
  const container = useRef(null)
  const trigger = useRef(null)
  const input = useRef(null)
  const [open, setOpen] = useState(false)
  useEffect(() => {
    if (!open) return
    input.current.focus()
    const dismiss = event => {
      if (!container.current.contains(event.target)) setOpen(false)
    }
    document.addEventListener('pointerdown', dismiss)
    return () => document.removeEventListener('pointerdown', dismiss)
  }, [open])

  function close() {
    setOpen(false)
    trigger.current.focus()
  }

  return <div className="field searchable-select" ref={container} onKeyDown={event => {
    if (event.key === 'Escape' && open) {
      event.preventDefault()
      event.stopPropagation()
      close()
    }
  }}>
    <span>{label}</span>
    <button type="button" className="select-trigger" aria-label={label} aria-expanded={open} disabled={disabled} ref={trigger} onClick={() => setOpen(!open)}>
      <span className="select-trigger-label">{value || placeholder}</span><ChevronDown size={16} />
    </button>
    {open && <div className="select-options">
      <label className="select-search"><Search size={16} aria-hidden="true" />
        <input type="search" aria-label={searchLabel} placeholder={searchLabel} value={term} onChange={event => onSearch(event.target.value)} ref={input} /></label>
      <div className="select-results">
        {options.length ? options.map(option => <button key={option.id} type="button" onClick={() => {
          onChange(option.id)
          onSearch('')
          close()
        }}>{option.name}</button>) : <p>{emptyText}</p>}
      </div>
    </div>}
  </div>
}
