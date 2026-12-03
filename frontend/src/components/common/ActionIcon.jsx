import { Link } from 'react-router-dom'
import { Button } from './UI'

export default function ActionIcon({ icon: Icon, label, to, href, ...props }) {
  const content = <><Icon size={17} aria-hidden="true" /><span className="action-tooltip" aria-hidden="true">{label}</span></>
  const attributes = { 'aria-label': label, ...props }
  if (to) return <Link to={to} className="button button-plain action-icon" {...attributes}>{content}</Link>
  if (href) return <a href={href} className="button button-plain action-icon" {...attributes}>{content}</a>
  return <Button variant="plain" className="action-icon" {...attributes}>{content}</Button>
}
