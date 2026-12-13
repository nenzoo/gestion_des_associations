import { useEffect, useMemo, useRef, useState } from 'react';
import { MAX_ADDITIONAL_IMAGES } from '../services/announcementApiService';
import './GalleryImagesField.css';

const ALLOWED_MIME_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);
const ALLOWED_EXT_REGEX = /\.(jpe?g|png|webp)$/i;
const MAX_FILE_SIZE_BYTES = 2 * 1024 * 1024; // 2 Mo

function formatFileSize(bytes) {
  if (!Number.isFinite(bytes) || bytes <= 0) {
    return '0 Ko';
  }
  if (bytes >= 1024 * 1024) {
    return `${(bytes / (1024 * 1024)).toFixed(2).replace('.', ',')} Mo`;
  }
  return `${Math.max(1, Math.round(bytes / 1024))} Ko`;
}

function GalleryImagesField({
  id = 'gallery-images-input',
  existingImages = [],
  removedImageIds = [],
  selectedFiles = [],
  onSelectedFilesChange,
  onToggleRemoveExisting,
  disabled = false,
  externalError = '',
}) {
  const inputRef = useRef(null);
  const [localError, setLocalError] = useState('');

  const filePreviews = useMemo(
    () =>
      selectedFiles.map((file, index) => ({
        key: `${file.name}-${file.size}-${file.lastModified}-${index}`,
        file,
        url: URL.createObjectURL(file),
      })),
    [selectedFiles]
  );

  useEffect(() => {
    return () => {
      filePreviews.forEach((item) => URL.revokeObjectURL(item.url));
    };
  }, [filePreviews]);

  const removedSet = useMemo(() => new Set(removedImageIds), [removedImageIds]);
  const keptExistingCount = existingImages.filter(
    (img) => !removedSet.has(img.id)
  ).length;
  const totalActiveCount = keptExistingCount + selectedFiles.length;
  const remainingSlots = Math.max(0, MAX_ADDITIONAL_IMAGES - totalActiveCount);

  const handleOpenPicker = () => {
    if (disabled || remainingSlots <= 0) {
      return;
    }
    inputRef.current?.click();
  };

  const handleFilesSelected = (event) => {
    const incoming = Array.from(event.target.files || []);
    if (inputRef.current) {
      inputRef.current.value = '';
    }
    if (incoming.length === 0) {
      return;
    }

    const accepted = [];
    const errors = [];

    for (const file of incoming) {
      const hasAllowedMime = file.type
        ? ALLOWED_MIME_TYPES.has(file.type.toLowerCase())
        : ALLOWED_EXT_REGEX.test(file.name || '');
      const hasAllowedExt = ALLOWED_EXT_REGEX.test(file.name || '');

      if (!hasAllowedMime || !hasAllowedExt) {
        errors.push(
          `« ${file.name} » : format non autorisé (JPEG, JPG, PNG ou WebP uniquement).`
        );
        continue;
      }

      if (file.size > MAX_FILE_SIZE_BYTES) {
        errors.push(`« ${file.name} » dépasse la taille maximale de 2 Mo.`);
        continue;
      }

      accepted.push(file);
    }

    if (accepted.length > remainingSlots) {
      errors.push(
        `Vous pouvez associer au maximum ${MAX_ADDITIONAL_IMAGES} images supplémentaires par article.`
      );
      accepted.splice(remainingSlots);
    }

    setLocalError(errors[0] || '');

    if (accepted.length > 0) {
      onSelectedFilesChange([...selectedFiles, ...accepted]);
    }
  };

  const handleRemoveQueuedFile = (targetIndex) => {
    setLocalError('');
    onSelectedFilesChange(
      selectedFiles.filter((_, index) => index !== targetIndex)
    );
  };

  const activeError = localError || externalError;

  return (
    <div className="management-modal__field gallery-field">
      <div className="gallery-field__header">
        <label htmlFor={id} className="management-modal__label">
          Images supplémentaires (facultatives)
        </label>
        <span className="gallery-field__counter">
          {totalActiveCount} / {MAX_ADDITIONAL_IMAGES}
        </span>
      </div>

      <input
        ref={inputRef}
        id={id}
        type="file"
        multiple
        accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
        className="gallery-field__input"
        onChange={handleFilesSelected}
        disabled={disabled || remainingSlots <= 0}
      />

      <div className="gallery-field__picker-row">
        <button
          type="button"
          className="cover-image-field__btn cover-image-field__btn--secondary"
          onClick={handleOpenPicker}
          disabled={disabled || remainingSlots <= 0}
        >
          {totalActiveCount > 0
            ? 'Ajouter d’autres images'
            : 'Ajouter des images'}
        </button>
        <span className="management-modal__hint">
          JPEG, JPG, PNG ou WebP · 2 Mo max par image · {MAX_ADDITIONAL_IMAGES}{' '}
          images max.
        </span>
      </div>

      {(existingImages.length > 0 || filePreviews.length > 0) && (
        <div className="gallery-field__grid">
          {existingImages.map((img) => {
            const isMarkedRemoved = removedSet.has(img.id);
            return (
              <div
                key={`existing-${img.id}`}
                className={`gallery-field__card ${
                  isMarkedRemoved ? 'gallery-field__card--removed' : ''
                }`}
              >
                <div className="gallery-field__thumb-wrap">
                  <img
                    src={img.imageUrl}
                    alt={img.caption || 'Image enregistrée de l’article'}
                    className="gallery-field__thumb"
                  />
                  {isMarkedRemoved && (
                    <span className="gallery-field__removed-pill">
                      Sera supprimée
                    </span>
                  )}
                </div>

                <div className="gallery-field__card-footer">
                  <span className="gallery-field__card-meta">Enregistrée</span>
                  <button
                    type="button"
                    className="gallery-field__card-btn"
                    onClick={() => onToggleRemoveExisting(img.id)}
                    disabled={disabled}
                  >
                    {isMarkedRemoved ? 'Conserver' : 'Supprimer'}
                  </button>
                </div>
              </div>
            );
          })}

          {filePreviews.map((item, index) => (
            <div key={item.key} className="gallery-field__card">
              <div className="gallery-field__thumb-wrap">
                <img
                  src={item.url}
                  alt={`Aperçu de ${item.file.name}`}
                  className="gallery-field__thumb"
                />
                <span className="gallery-field__new-pill">Nouvelle</span>
              </div>

              <div className="gallery-field__card-footer">
                <span
                  className="gallery-field__card-meta"
                  title={item.file.name}
                >
                  {formatFileSize(item.file.size)}
                </span>
                <button
                  type="button"
                  className="gallery-field__card-btn"
                  onClick={() => handleRemoveQueuedFile(index)}
                  disabled={disabled}
                >
                  Retirer
                </button>
              </div>
            </div>
          ))}
        </div>
      )}

      {activeError && (
        <p className="management-modal__error" role="alert">
          {activeError}
        </p>
      )}
    </div>
  );
}

export default GalleryImagesField;
