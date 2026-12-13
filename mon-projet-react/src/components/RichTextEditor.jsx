import { useEffect, useState } from 'react';
import { EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import Link from '@tiptap/extension-link';
import './RichTextEditor.css';

function isSafeLinkHref(rawUrl) {
  const trimmed = String(rawUrl || '').trim();
  if (!trimmed) {
    return false;
  }
  const lower = trimmed.toLowerCase();
  return (
    lower.startsWith('https://') ||
    lower.startsWith('http://') ||
    lower.startsWith('mailto:')
  );
}

function RichTextEditor({
  id = 'rich-text-editor',
  value = '',
  onChange,
  disabled = false,
  placeholder = 'Rédigez votre article structuré (titres, paragraphes, listes, liens)…',
}) {
  const [showLinkInput, setShowLinkInput] = useState(false);
  const [linkUrl, setLinkUrl] = useState('');
  const [linkError, setLinkError] = useState('');

  const editor = useEditor({
    extensions: [
      StarterKit.configure({
        heading: { levels: [2, 3] },
        link: false,
        blockquote: false,
        codeBlock: false,
        code: false,
        horizontalRule: false,
        strike: false,
      }),
      Link.configure({
        openOnClick: false,
        autolink: true,
        protocols: ['http', 'https', 'mailto'],
        HTMLAttributes: {
          rel: 'noopener noreferrer',
          target: '_blank',
        },
      }),
    ],
    content: value || '',
    editable: !disabled,
    onUpdate: ({ editor: currentEditor }) => {
      const html = currentEditor.getHTML();
      onChange?.(html);
    },
    editorProps: {
      attributes: {
        id,
        class: 'rich-editor__content',
        'aria-label': 'Contenu détaillé de l’article',
        'data-placeholder': placeholder,
      },
    },
  });

  useEffect(() => {
    if (!editor) {
      return;
    }
    editor.setEditable(!disabled);
  }, [editor, disabled]);

  useEffect(() => {
    if (!editor) {
      return;
    }
    const currentHtml = editor.getHTML();
    const nextValue = value || '';
    if (nextValue !== currentHtml) {
      editor.commands.setContent(nextValue, { emitUpdate: false });
    }
  }, [editor, value]);

  if (!editor) {
    return null;
  }

  const handleOpenLinkBar = () => {
    const previousUrl = editor.getAttributes('link').href || 'https://';
    setLinkUrl(previousUrl);
    setLinkError('');
    setShowLinkInput((prev) => !prev);
  };

  const handleApplyLink = () => {
    const trimmed = linkUrl.trim();
    if (!trimmed) {
      editor.chain().focus().extendMarkRange('link').unsetLink().run();
      setShowLinkInput(false);
      setLinkError('');
      return;
    }

    const normalized =
      trimmed.startsWith('http://') ||
      trimmed.startsWith('https://') ||
      trimmed.startsWith('mailto:')
        ? trimmed
        : `https://${trimmed}`;

    if (!isSafeLinkHref(normalized)) {
      setLinkError(
        'Seuls les liens https://, http:// ou mailto: sont autorisés.'
      );
      return;
    }

    editor
      .chain()
      .focus()
      .extendMarkRange('link')
      .setLink({ href: normalized })
      .run();

    setShowLinkInput(false);
    setLinkError('');
  };

  const handleRemoveLink = () => {
    editor.chain().focus().extendMarkRange('link').unsetLink().run();
    setShowLinkInput(false);
    setLinkError('');
  };

  const isEmpty = editor.isEmpty;

  return (
    <div
      className={`rich-editor ${disabled ? 'rich-editor--disabled' : ''}`}
      data-empty={isEmpty ? 'true' : 'false'}
    >
      <div
        className="rich-editor__toolbar"
        role="toolbar"
        aria-label="Mise en forme de l’article"
      >
        <button
          type="button"
          className={`rich-editor__tool ${
            editor.isActive('paragraph') ? 'rich-editor__tool--active' : ''
          }`}
          onClick={() => editor.chain().focus().setParagraph().run()}
          disabled={disabled}
          aria-pressed={editor.isActive('paragraph')}
          title="Paragraphe"
        >
          P
        </button>

        <button
          type="button"
          className={`rich-editor__tool ${
            editor.isActive('heading', { level: 2 })
              ? 'rich-editor__tool--active'
              : ''
          }`}
          onClick={() =>
            editor.chain().focus().toggleHeading({ level: 2 }).run()
          }
          disabled={disabled}
          aria-pressed={editor.isActive('heading', { level: 2 })}
          title="Titre principal (H2)"
        >
          H2
        </button>

        <button
          type="button"
          className={`rich-editor__tool ${
            editor.isActive('heading', { level: 3 })
              ? 'rich-editor__tool--active'
              : ''
          }`}
          onClick={() =>
            editor.chain().focus().toggleHeading({ level: 3 }).run()
          }
          disabled={disabled}
          aria-pressed={editor.isActive('heading', { level: 3 })}
          title="Sous-titre (H3)"
        >
          H3
        </button>

        <span className="rich-editor__sep" aria-hidden="true" />

        <button
          type="button"
          className={`rich-editor__tool ${
            editor.isActive('bold') ? 'rich-editor__tool--active' : ''
          }`}
          onClick={() => editor.chain().focus().toggleBold().run()}
          disabled={disabled}
          aria-pressed={editor.isActive('bold')}
          title="Gras"
        >
          <strong>G</strong>
        </button>

        <button
          type="button"
          className={`rich-editor__tool ${
            editor.isActive('italic') ? 'rich-editor__tool--active' : ''
          }`}
          onClick={() => editor.chain().focus().toggleItalic().run()}
          disabled={disabled}
          aria-pressed={editor.isActive('italic')}
          title="Italique"
        >
          <em>I</em>
        </button>

        <span className="rich-editor__sep" aria-hidden="true" />

        <button
          type="button"
          className={`rich-editor__tool ${
            editor.isActive('bulletList') ? 'rich-editor__tool--active' : ''
          }`}
          onClick={() => editor.chain().focus().toggleBulletList().run()}
          disabled={disabled}
          aria-pressed={editor.isActive('bulletList')}
          title="Liste à puces"
        >
          • Liste
        </button>

        <button
          type="button"
          className={`rich-editor__tool ${
            editor.isActive('orderedList') ? 'rich-editor__tool--active' : ''
          }`}
          onClick={() => editor.chain().focus().toggleOrderedList().run()}
          disabled={disabled}
          aria-pressed={editor.isActive('orderedList')}
          title="Liste numérotée"
        >
          1. Liste
        </button>

        <span className="rich-editor__sep" aria-hidden="true" />

        <button
          type="button"
          className={`rich-editor__tool ${
            editor.isActive('link') || showLinkInput
              ? 'rich-editor__tool--active'
              : ''
          }`}
          onClick={handleOpenLinkBar}
          disabled={disabled}
          aria-pressed={editor.isActive('link')}
          title="Ajouter ou modifier un lien"
        >
          Lien
        </button>

        {editor.isActive('link') && (
          <button
            type="button"
            className="rich-editor__tool"
            onClick={handleRemoveLink}
            disabled={disabled}
            title="Retirer le lien"
          >
            Retirer lien
          </button>
        )}
      </div>

      {showLinkInput && (
        <div className="rich-editor__link-bar">
          <input
            type="url"
            className="rich-editor__link-input"
            value={linkUrl}
            onChange={(event) => {
              setLinkUrl(event.target.value);
              if (linkError) {
                setLinkError('');
              }
            }}
            placeholder="https://uiz.ac.ma/..."
            aria-label="Adresse URL du lien"
            disabled={disabled}
            onKeyDown={(event) => {
              if (event.key === 'Enter') {
                event.preventDefault();
                handleApplyLink();
              }
            }}
          />
          <button
            type="button"
            className="rich-editor__link-apply"
            onClick={handleApplyLink}
            disabled={disabled}
          >
            Appliquer
          </button>
          <button
            type="button"
            className="rich-editor__link-cancel"
            onClick={() => {
              setShowLinkInput(false);
              setLinkError('');
            }}
            disabled={disabled}
          >
            Fermer
          </button>
          {linkError && (
            <p className="rich-editor__link-error" role="alert">
              {linkError}
            </p>
          )}
        </div>
      )}

      <div className="rich-editor__body">
        {isEmpty && (
          <p className="rich-editor__placeholder" aria-hidden="true">
            {placeholder}
          </p>
        )}
        <EditorContent editor={editor} />
      </div>
    </div>
  );
}

export default RichTextEditor;
