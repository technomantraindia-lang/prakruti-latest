import React, { useEffect, useState } from 'react'
import { motion, AnimatePresence } from 'framer-motion'
import './PromotionalOfferPopup.css'
import { api } from '../../services/api'

export default function PromotionalOfferPopup({ onNavigate }) {
  const [posters, setPosters] = useState([])
  const [currentIndex, setCurrentIndex] = useState(0)
  const [isOpen, setIsOpen] = useState(false)

  useEffect(() => {
    let isMounted = true
    let openTimer = null

    api.getOfferPopups().then((data) => {
      if (!isMounted) return
      if (Array.isArray(data) && data.length > 0) {
        setPosters(data)
        setCurrentIndex(0)
        openTimer = window.setTimeout(() => {
          if (isMounted) setIsOpen(true)
        }, 450)
      }
    }).catch(() => {})

    return () => {
      isMounted = false
      if (openTimer) window.clearTimeout(openTimer)
    }
  }, [])

  useEffect(() => {
    if (isOpen) {
      const prev = document.body.style.overflow
      document.body.style.overflow = 'hidden'
      return () => {
        document.body.style.overflow = prev
      }
    }
  }, [isOpen])

  if (!isOpen || posters.length === 0) {
    return null
  }

  const currentPoster = posters[currentIndex]
  if (!currentPoster) {
    return null
  }

  const totalPosters = posters.length
  const hasMultiple = totalPosters > 1
  const isLast = currentIndex >= totalPosters - 1

  const handleCancelClick = (e) => {
    e?.stopPropagation()
    if (!isLast) {
      setCurrentIndex((prev) => prev + 1)
    } else {
      setIsOpen(false)
    }
  }

  const handleBackdropClick = (e) => {
    e.stopPropagation()
  }

  const isVideo = currentPoster.media_type === 'video'

  return (
    <AnimatePresence>
      {isOpen && (
        <div
          className="promo-popup-backdrop"
          onClick={handleBackdropClick}
          role="dialog"
          aria-modal="true"
          aria-label={currentPoster.title || 'Special Promotional Offer'}
        >
          <motion.div
            key={currentPoster.id || currentIndex}
            className="promo-popup-card promo-popup-card--media-only"
            initial={{ opacity: 0, scale: 0.94, y: 15 }}
            animate={{ opacity: 1, scale: 1, y: 0 }}
            exit={{ opacity: 0, scale: 0.94, y: 15 }}
            transition={{ duration: 0.28, ease: [0.16, 1, 0.3, 1] }}
            onClick={(e) => e.stopPropagation()}
          >
            <button
              type="button"
              className="promo-popup-close-btn promo-popup-close-btn--floating"
              onClick={handleCancelClick}
              title={isLast ? 'Close poster' : 'Next poster'}
              aria-label={isLast ? 'Close poster' : 'Next poster'}
            >
              ✕
            </button>

            <div className="promo-popup-media-only">
              {isVideo ? (
                <video
                  src={currentPoster.media_url}
                  className="promo-popup-media-element"
                  autoPlay
                  loop
                  muted
                  playsInline
                  controls={false}
                />
              ) : (
                <img
                  src={currentPoster.media_url}
                  alt={currentPoster.title || 'Promotional Offer Poster'}
                  className="promo-popup-media-element"
                  loading="eager"
                />
              )}

              {hasMultiple && (
                <div className="promo-popup-dots-indicator">
                  {posters.map((_, i) => (
                    <span
                      key={i}
                      className={`promo-dot ${i === currentIndex ? 'active' : ''} ${i < currentIndex ? 'completed' : ''}`}
                    />
                  ))}
                </div>
              )}
            </div>
          </motion.div>
        </div>
      )}
    </AnimatePresence>
  )
}
