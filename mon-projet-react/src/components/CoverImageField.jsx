import { useEffect, useMemo, useRef, useState } from 'react';
import './CoverImageField.css';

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

function CoverImageField({
  id = 'cover-image-input',
  label = 'Image de couverture (facultative)',
  existingImageUrl = null,
  selectedFile = null,
  removeExisting = false,
  onFileSelect,
  onRemoveExistingChange,
  disabled = false,
  externalError = '',
}) {
  const inputRef = useRef(null);
  const [localError, setLocalError] = useState('');

  const previewUrl = useMemo(
    () => (selectedFile ? URL.createObjectURL(selectedFile) : null),
    [selectedFile]
  );

  useEffect(() => {
    return () => {
      if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
      }
    };
  }, [previewUrl]);

  const resetFileInput = () => {
    if (inputRef.current) {
      inputRef.current.value = '';
    }
  };

  const handleOpenPicker = () => {
    if (disabled) {
      return;
    }
    inputRef.current?.click();
  };

  const handleFileChange = (event) => {
    const file = event.target.files?.[0] || null;
    if (!file) {
      return;
    }

    const hasAllowedMime = file.type
      ? ALLOWED_MIME_TYPES.has(file.type.toLowerCase())
      : ALLOWED_EXT_REGEX.test(file.name || '');
    const hasAllowedExt = ALLOWED_EXT_REGEX.test(file.name || '');

    if (!hasAllowedMime || !hasAllowedExt) {
      resetFileInput();
      onFileSelect(null);
      setLocalError(
        'Format non autorisé. Choisissez une image JPEG, JPG, PNG ou WebP.'
      );
      return;
    }

    if (file.size > MAX_FILE_SIZE_BYTES) {
      resetFileInput();
      onFileSelect(null);
      setLocalError('L’image dépasse la taille maximale autorisée de 2 Mo.');
      return;
    }

    setLocalError('');
    onFileSelect(file);
    if (removeExisting) {
      onRemoveExistingChange(false);
    }
  };

  const handleClearSelection = () => {
    resetFileInput();
    setLocalError('');
    onFileSelect(null);
  };

  const handleMarkRemoveExisting = () => {
    resetFileInput();
    setLocalError('');
    onFileSelect(null);
    onRemoveExistingChange(true);
  };

  const handleRestoreExisting = () => {
    setLocalError('');
    onRemoveExistingChange(false);
  };

  const activeError = localError || externalError;
  const activePreviewUrl =
    previewUrl || (!removeExisting ? existingImageUrl : null);

  return (
    <div className="management-modal__field cover-image-field">
      <label htmlFor={id} className="management-modal__label">
        {label}
      </label>

      <input
        ref={inputRef}
        id={id}
        type="file"
        accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp"
        className="cover-image-field__input"
        onChange={handleFileChange}
        disabled={disabled}
      />

      {activePreviewUrl ? (
        <div className="cover-image-field__preview-box">
          <div className="cover-image-field__media">
            <img
              src={activePreviewUrl}
              alt={
                selectedFile
                  ? 'Aperçu de la nouvelle image de couverture'
                  : 'Image de couverture actuelle'
              }
              className="cover-image-field__img"
            />
          </div>

          <div className="cover-image-field__footer">
            <p className="cover-image-field__meta">
              {selectedFile
                ? `${selectedFile.name} · ${formatFileSize(selectedFile.size)}`
                : 'Image actuelle enregistrée'}
            </p>

            <div className="cover-image-field__actions">
              <button
                type="button"
                className="cover-image-field__btn cover-image-field__btn--secondary"
                onClick={handleOpenPicker}
                disabled={disabled}
              >
                Remplacer l’image
              </button>

              {selectedFile ? (
                <button
                  type="button"
                  className="cover-image-field__btn cover-image-field__btn--danger"
                  onClick={handleClearSelection}
                  disabled={disabled}
                >
                  Retirer la sélection
                </button>
              ) : (
                <button
                  type="button"
                  className="cover-image-field__btn cover-image-field__btn--danger"
                  onClick={handleMarkRemoveExisting}
                  disabled={disabled}
                >
                  Supprimer l’image
                </button>
              )}
            </div>
          </div>
        </div>
      ) : existingImageUrl && removeExisting ? (
        <div className="cover-image-field__removed-box">
          <p className="cover-image-field__removed-text">
            L’image actuelle sera supprimée lors de l’enregistrement.
          </p>
          <div className="cover-image-field__actions">
            <button
              type="button"
              className="cover-image-field__btn cover-image-field__btn--secondary"
              onClick={handleOpenPicker}
              disabled={disabled}
            >
              Choisir une nouvelle image
            </button>
            <button
              type="button"
              className="cover-image-field__btn cover-image-field__btn--secondary"
              onClick={handleRestoreExisting}
              disabled={disabled}
            >
              Conserver l’image actuelle
            </button>
          </div>
        </div>
      ) : (
        <div className="cover-image-field__empty-box">
          <button
            type="button"
            className="cover-image-field__btn cover-image-field__btn--secondary"
            onClick={handleOpenPicker}
            disabled={disabled}
          >
            Choisir une image
          </button>
          <span className="management-modal__hint">
            Formats acceptés : JPEG, JPG, PNG ou WebP · 2 Mo max.
          </span>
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

export default CoverImageField;
